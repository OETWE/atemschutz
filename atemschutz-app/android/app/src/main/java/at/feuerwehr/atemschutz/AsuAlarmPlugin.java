package at.feuerwehr.atemschutz;

import android.Manifest;
import android.app.NotificationManager;
import android.content.Context;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Build;
import android.os.PowerManager;
import android.provider.Settings;

import androidx.core.app.ActivityCompat;
import androidx.core.app.NotificationManagerCompat;
import androidx.core.content.ContextCompat;

import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;

/** Brücke zwischen der App-Oberfläche (JavaScript) und dem Alarm-Hintergrunddienst. */
@CapacitorPlugin(name = "AsuAlarm")
public class AsuAlarmPlugin extends Plugin {

    private Context ctx() { return getContext(); }

    @PluginMethod
    public void start(PluginCall call) {
        String url = call.getString("url", ""), token = call.getString("token", "");
        int interval = call.getInt("interval", 5);
        AlarmService.prefs(ctx()).edit()
            .putString("url", url).putString("token", token).putInt("intervalSec", interval)
            .putBoolean("enabled", true).apply();
        Intent s = new Intent(ctx(), AlarmService.class).setAction(AlarmService.ACTION_START);
        try {
            ContextCompat.startForegroundService(ctx(), s);
            call.resolve(status());
        } catch (Exception e) {
            call.reject("Hintergrunddienst konnte nicht starten: " + e.getMessage());
        }
    }

    @PluginMethod
    public void stop(PluginCall call) {
        AlarmService.prefs(ctx()).edit().putBoolean("enabled", false).apply();
        ctx().stopService(new Intent(ctx(), AlarmService.class));
        call.resolve(status());
    }

    @PluginMethod
    public void ack(PluginCall call) {
        long t = (long) (double) call.getDouble("t", 0.0);
        AlarmService.quittieren(ctx(), t);
        if (AlarmService.running && AlarmService.ringingT == t) {
            Intent s = new Intent(ctx(), AlarmService.class).setAction(AlarmService.ACTION_ACK).putExtra("t", t);
            try { ContextCompat.startForegroundService(ctx(), s); } catch (Exception e) { /* egal */ }
        }
        call.resolve(status());
    }

    @PluginMethod
    public void test(PluginCall call) {
        Intent s = new Intent(ctx(), AlarmService.class).setAction(AlarmService.ACTION_TEST);
        try {
            ContextCompat.startForegroundService(ctx(), s);
            call.resolve();
        } catch (Exception e) {
            call.reject("Probealarm nicht möglich: " + e.getMessage());
        }
    }

    @PluginMethod
    public void status(PluginCall call) { call.resolve(status()); }

    private JSObject status() {
        Context c = ctx();
        JSObject o = new JSObject();
        o.put("running", AlarmService.running);
        o.put("enabled", AlarmService.prefs(c).getBoolean("enabled", false));
        o.put("ackT", (double) AlarmService.prefs(c).getLong("ackT", 0));
        o.put("ringingT", (double) AlarmService.ringingT);
        o.put("notifications", NotificationManagerCompat.from(c).areNotificationsEnabled());
        boolean full = true;
        if (Build.VERSION.SDK_INT >= 34) {
            NotificationManager nm = (NotificationManager) c.getSystemService(Context.NOTIFICATION_SERVICE);
            full = nm.canUseFullScreenIntent();
        }
        o.put("fullScreen", full);
        PowerManager pm = (PowerManager) c.getSystemService(Context.POWER_SERVICE);
        o.put("battery", Build.VERSION.SDK_INT < 23 || pm.isIgnoringBatteryOptimizations(c.getPackageName()));
        return o;
    }

    @PluginMethod
    public void erlaubeBenachrichtigungen(PluginCall call) {
        if (Build.VERSION.SDK_INT >= 33 && ContextCompat.checkSelfPermission(ctx(), Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED
            && getActivity() != null) {
            ActivityCompat.requestPermissions(getActivity(), new String[]{Manifest.permission.POST_NOTIFICATIONS}, 4711);
        } else {
            Intent i = new Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, ctx().getPackageName());
            oeffnen(i);
        }
        call.resolve();
    }

    @PluginMethod
    public void erlaubeAkku(PluginCall call) {
        Intent i = new Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:" + ctx().getPackageName()));
        if (!oeffnen(i)) oeffnen(new Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS));
        call.resolve();
    }

    @PluginMethod
    public void erlaubeVollbild(PluginCall call) {
        if (Build.VERSION.SDK_INT >= 34) {
            oeffnen(new Intent(Settings.ACTION_MANAGE_APP_USE_FULL_SCREEN_INTENT, Uri.parse("package:" + ctx().getPackageName())));
        }
        call.resolve();
    }

    private boolean oeffnen(Intent i) {
        try {
            i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            ctx().startActivity(i);
            return true;
        } catch (Exception e) {
            return false;
        }
    }
}
