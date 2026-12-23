package at.feuerwehr.atemschutz;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.ServiceInfo;
import android.media.AudioAttributes;
import android.media.AudioManager;
import android.media.MediaPlayer;
import android.media.RingtoneManager;
import android.net.Uri;
import android.os.Build;
import android.os.IBinder;
import android.os.PowerManager;
import android.os.VibrationEffect;
import android.os.Vibrator;

import androidx.core.app.NotificationCompat;

import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;

/**
 * Hintergrunddienst für den „Alarm an alle“, ohne Google-Dienste.
 * Fragt alle paar Sekunden den eigenen Webserver (api.php, Aktion alarm_status) ab.
 * Bei einem neuen Alarm: Vollbild-Meldung über dem Sperrbildschirm, Sirene auf dem
 * Wecker-Kanal (klingt auch bei lautlos) und Vibration, bis „Gesehen“ getippt wird.
 */
public class AlarmService extends Service {
    static final String PREFS = "asu_alarm";
    static final String ACTION_START = "at.feuerwehr.atemschutz.ALARM_START";
    static final String ACTION_ACK = "at.feuerwehr.atemschutz.ALARM_ACK";
    static final String ACTION_TEST = "at.feuerwehr.atemschutz.ALARM_TEST";
    static final String CH_RUN = "asu_bereit";
    static final String CH_ALARM = "asu_alarm";
    static final int ID_RUN = 41;
    static final int ID_ALARM = 42;

    static volatile boolean running = false;
    static volatile long ringingT = 0;
    static volatile String ringingText = "";
    static volatile String ringingBy = "";

    private Thread worker;
    private volatile boolean stop = false;
    private PowerManager.WakeLock wakeLock;
    private MediaPlayer player;
    private Integer alteLautstaerke = null;
    private String status = "Bereit";

    static SharedPreferences prefs(Context c) { return c.getSharedPreferences(PREFS, Context.MODE_PRIVATE); }

    @Override public IBinder onBind(Intent intent) { return null; }

    @Override
    public void onCreate() {
        super.onCreate();
        kanaele(this);
    }

    static void kanaele(Context c) {
        if (Build.VERSION.SDK_INT < 26) return;
        NotificationManager nm = (NotificationManager) c.getSystemService(Context.NOTIFICATION_SERVICE);
        NotificationChannel run = new NotificationChannel(CH_RUN, "Alarm-Bereitschaft", NotificationManager.IMPORTANCE_LOW);
        run.setDescription("Zeigt an, dass die App auf Alarme wartet.");
        run.setShowBadge(false);
        nm.createNotificationChannel(run);
        NotificationChannel al = new NotificationChannel(CH_ALARM, "Alarm an alle", NotificationManager.IMPORTANCE_HIGH);
        al.setDescription("Kritischer Alarm im Einsatz.");
        al.setSound(null, null); // Sirene spielt der Dienst selbst auf dem Wecker-Kanal
        al.enableVibration(false);
        al.setLockscreenVisibility(Notification.VISIBILITY_PUBLIC);
        al.setBypassDnd(true);
        nm.createNotificationChannel(al);
    }

    @Override
    public int onStartCommand(Intent intent, int flags, int startId) {
        String action = intent != null ? intent.getAction() : null;
        vordergrund();
        if (ACTION_ACK.equals(action)) {
            long t = intent.getLongExtra("t", ringingT);
            quittieren(this, t);
            sireneAus();
            if (!prefs(this).getBoolean("enabled", false)) { beenden(); return START_NOT_STICKY; }
            if (worker == null) starteAbfrage();
            return START_STICKY;
        }
        if (ACTION_TEST.equals(action)) {
            alarm(-1, "Probealarm", "Test auf diesem Gerät");
        }
        if (!prefs(this).getBoolean("enabled", false) && !ACTION_TEST.equals(action)) { beenden(); return START_NOT_STICKY; }
        if (worker == null && prefs(this).getBoolean("enabled", false)) starteAbfrage();
        return START_STICKY;
    }

    private void vordergrund() {
        Notification n = laufMeldung();
        if (Build.VERSION.SDK_INT >= 34) startForeground(ID_RUN, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE);
        else startForeground(ID_RUN, n);
        running = true;
    }

    private Notification laufMeldung() {
        Intent open = new Intent(this, MainActivity.class).setFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_SINGLE_TOP);
        PendingIntent pi = PendingIntent.getActivity(this, 1, open, PendingIntent.FLAG_IMMUTABLE | PendingIntent.FLAG_UPDATE_CURRENT);
        return new NotificationCompat.Builder(this, CH_RUN)
            .setSmallIcon(android.R.drawable.ic_lock_idle_alarm)
            .setContentTitle("Alarm-Bereitschaft")
            .setContentText(status)
            .setOngoing(true)
            .setOnlyAlertOnce(true)
            .setPriority(NotificationCompat.PRIORITY_LOW)
            .setContentIntent(pi)
            .build();
    }

    private void statusSetzen(String s) {
        if (s.equals(status)) return;
        status = s;
        try { ((NotificationManager) getSystemService(NOTIFICATION_SERVICE)).notify(ID_RUN, laufMeldung()); } catch (Exception e) { /* egal */ }
    }

    private void starteAbfrage() {
        stop = false;
        PowerManager pm = (PowerManager) getSystemService(POWER_SERVICE);
        wakeLock = pm.newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "atemschutz:alarm");
        wakeLock.setReferenceCounted(false);
        wakeLock.acquire();
        worker = new Thread(() -> {
            while (!stop) {
                abfragen();
                long ms = Math.max(3000, prefs(this).getInt("intervalSec", 5) * 1000L);
                try { Thread.sleep(ms); } catch (InterruptedException e) { break; }
            }
        }, "asu-alarm");
        worker.start();
    }

    private void abfragen() {
        SharedPreferences p = prefs(this);
        String url = p.getString("url", ""), token = p.getString("token", "");
        if (url.isEmpty() || token.isEmpty()) { statusSetzen("Nicht angemeldet"); return; }
        HttpURLConnection con = null;
        try {
            con = (HttpURLConnection) new URL(url).openConnection();
            con.setConnectTimeout(8000);
            con.setReadTimeout(8000);
            con.setRequestMethod("POST");
            con.setDoOutput(true);
            con.setUseCaches(false);
            con.setRequestProperty("Content-Type", "application/json");
            con.setRequestProperty("X-ASU-Token", token);
            try (OutputStream os = con.getOutputStream()) { os.write("{\"action\":\"alarm_status\"}".getBytes(StandardCharsets.UTF_8)); }
            int code = con.getResponseCode();
            if (code == 401) { statusSetzen("Bitte in der App neu anmelden"); return; }
            InputStream in = code < 400 ? con.getInputStream() : con.getErrorStream();
            ByteArrayOutputStream buf = new ByteArrayOutputStream();
            byte[] b = new byte[4096]; int n;
            while (in != null && (n = in.read(b)) > 0) buf.write(b, 0, n);
            JSONObject j = new JSONObject(buf.toString("UTF-8"));
            if (!j.optBoolean("ok")) { statusSetzen("Webserver: " + j.optString("error", "Fehler")); return; }
            statusSetzen(j.optBoolean("empfang", true) ? "Wartet auf Alarme" : "Dieses Konto bekommt keinen Alarm");
            JSONObject a = j.optJSONObject("alarm");
            if (a == null) {
                if (ringingT > 0) sireneAus(); // anderswo beendet
                return;
            }
            long t = (long) a.optDouble("t", 0);
            if (t > 0 && t != p.getLong("ackT", 0) && t != ringingT) {
                alarm(t, a.optString("text", "Alarm"), a.optString("by", ""));
            }
        } catch (Exception e) {
            statusSetzen("Keine Verbindung zum Webserver");
        } finally {
            if (con != null) con.disconnect();
        }
    }

    private synchronized void alarm(long t, String text, String by) {
        ringingT = t; ringingText = text; ringingBy = by;
        Intent full = new Intent(this, AlarmActivity.class)
            .setFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_NO_USER_ACTION);
        PendingIntent fullPi = PendingIntent.getActivity(this, 2, full, PendingIntent.FLAG_IMMUTABLE | PendingIntent.FLAG_UPDATE_CURRENT);
        Intent ack = new Intent(this, AlarmService.class).setAction(ACTION_ACK).putExtra("t", t);
        PendingIntent ackPi = Build.VERSION.SDK_INT >= 26
            ? PendingIntent.getForegroundService(this, 3, ack, PendingIntent.FLAG_IMMUTABLE | PendingIntent.FLAG_UPDATE_CURRENT)
            : PendingIntent.getService(this, 3, ack, PendingIntent.FLAG_IMMUTABLE | PendingIntent.FLAG_UPDATE_CURRENT);
        Notification n = new NotificationCompat.Builder(this, CH_ALARM)
            .setSmallIcon(android.R.drawable.ic_dialog_alert)
            .setContentTitle("ALARM")
            .setContentText(text + (by.isEmpty() ? "" : " · " + by))
            .setStyle(new NotificationCompat.BigTextStyle().bigText(text + (by.isEmpty() ? "" : "\nausgelöst von " + by)))
            .setPriority(NotificationCompat.PRIORITY_MAX)
            .setCategory(NotificationCompat.CATEGORY_ALARM)
            .setVisibility(NotificationCompat.VISIBILITY_PUBLIC)
            .setOngoing(true)
            .setAutoCancel(false)
            .setColor(0xFFC0211A)
            .setFullScreenIntent(fullPi, true)
            .setContentIntent(fullPi)
            .addAction(0, "Gesehen", ackPi)
            .build();
        n.flags |= Notification.FLAG_INSISTENT;
        ((NotificationManager) getSystemService(NOTIFICATION_SERVICE)).notify(ID_ALARM, n);
        sireneAn();
        try { startActivity(full); } catch (Exception e) { /* im Hintergrund nicht erlaubt: Vollbild-Meldung übernimmt */ }
    }

    private synchronized void sireneAn() {
        AudioManager am = (AudioManager) getSystemService(AUDIO_SERVICE);
        try {
            if (alteLautstaerke == null) alteLautstaerke = am.getStreamVolume(AudioManager.STREAM_ALARM);
            am.setStreamVolume(AudioManager.STREAM_ALARM, am.getStreamMaxVolume(AudioManager.STREAM_ALARM), 0);
        } catch (Exception e) { /* z. B. bei „Nicht stören“ nicht erlaubt */ }
        if (player == null) {
            try {
                // Eigener Sirenenton (res/raw/sirene.wav), sonst der Wecker-Ton des Geräts
                Uri ton = Uri.parse("android.resource://" + getPackageName() + "/" + R.raw.sirene);
                player = new MediaPlayer();
                player.setAudioAttributes(new AudioAttributes.Builder()
                    .setUsage(AudioAttributes.USAGE_ALARM)
                    .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                    .build());
                try { player.setDataSource(this, ton); }
                catch (Exception e) {
                    player.reset();
                    player.setAudioAttributes(new AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_ALARM).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build());
                    player.setDataSource(this, RingtoneManager.getDefaultUri(RingtoneManager.TYPE_ALARM));
                }
                player.setLooping(true);
                player.prepare();
                player.start();
            } catch (Exception e) {
                player = null;
            }
        }
        Vibrator v = (Vibrator) getSystemService(VIBRATOR_SERVICE);
        if (v != null) {
            long[] muster = {0, 800, 400, 800, 400};
            if (Build.VERSION.SDK_INT >= 26) v.vibrate(VibrationEffect.createWaveform(muster, 0));
            else v.vibrate(muster, 0);
        }
    }

    private synchronized void sireneAus() {
        ringingT = 0;
        if (player != null) { try { player.stop(); player.release(); } catch (Exception e) { /* egal */ } player = null; }
        Vibrator v = (Vibrator) getSystemService(VIBRATOR_SERVICE);
        if (v != null) v.cancel();
        if (alteLautstaerke != null) {
            try { ((AudioManager) getSystemService(AUDIO_SERVICE)).setStreamVolume(AudioManager.STREAM_ALARM, alteLautstaerke, 0); } catch (Exception e) { /* egal */ }
            alteLautstaerke = null;
        }
        ((NotificationManager) getSystemService(NOTIFICATION_SERVICE)).cancel(ID_ALARM);
        AlarmActivity.schliessen();
    }

    static void quittieren(Context c, long t) {
        if (t > 0) prefs(c).edit().putLong("ackT", t).apply();
    }

    private void beenden() {
        stop = true;
        if (worker != null) worker.interrupt();
        worker = null;
        sireneAus();
        if (wakeLock != null && wakeLock.isHeld()) wakeLock.release();
        running = false;
        stopForeground(true);
        stopSelf();
    }

    @Override
    public void onDestroy() {
        stop = true;
        if (worker != null) worker.interrupt();
        sireneAus();
        if (wakeLock != null && wakeLock.isHeld()) wakeLock.release();
        running = false;
        super.onDestroy();
    }
}
