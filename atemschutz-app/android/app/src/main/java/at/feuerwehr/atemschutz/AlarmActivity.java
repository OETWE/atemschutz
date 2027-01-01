package at.feuerwehr.atemschutz;

import android.app.Activity;
import android.app.KeyguardManager;
import android.content.Intent;
import android.graphics.Color;
import android.graphics.Typeface;
import android.os.Build;
import android.os.Bundle;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.WindowManager;
import android.widget.Button;
import android.widget.LinearLayout;
import android.widget.TextView;

import java.lang.ref.WeakReference;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;

/** Roter Vollbild-Alarm, auch über dem Sperrbildschirm. Schließt nur mit „Gesehen“. */
public class AlarmActivity extends Activity {
    private static WeakReference<AlarmActivity> aktuell = new WeakReference<>(null);

    static void schliessen() {
        AlarmActivity a = aktuell.get();
        if (a != null) a.runOnUiThread(a::finish);
    }

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        aktuell = new WeakReference<>(this);
        if (Build.VERSION.SDK_INT >= 27) {
            setShowWhenLocked(true);
            setTurnScreenOn(true);
        } else {
            getWindow().addFlags(WindowManager.LayoutParams.FLAG_SHOW_WHEN_LOCKED | WindowManager.LayoutParams.FLAG_TURN_SCREEN_ON);
        }
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);

        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        box.setGravity(Gravity.CENTER);
        box.setBackgroundColor(Color.rgb(192, 33, 26));
        int pad = dp(28);
        box.setPadding(pad, pad, pad, pad);

        TextView kopf = text("ALARM", 52, true);
        TextView was = text(AlarmService.ringingText.isEmpty() ? "Alarm" : AlarmService.ringingText, 28, true);
        long t = AlarmService.ringingT;
        String zeit = t > 0 ? new SimpleDateFormat("HH:mm", Locale.GERMANY).format(new Date(t)) + " Uhr" : "";
        String wer = AlarmService.ringingBy.isEmpty() ? zeit : (zeit.isEmpty() ? "" : zeit + " · ") + "ausgelöst von " + AlarmService.ringingBy;
        TextView wt = text(wer, 18, false);

        Button ok = new Button(this);
        ok.setText("Gesehen");
        ok.setTextSize(TypedValue.COMPLEX_UNIT_SP, 22);
        ok.setAllCaps(false);
        ok.setTextColor(Color.rgb(18, 20, 23));
        ok.setBackgroundColor(Color.WHITE);
        ok.setMinHeight(dp(64));
        ok.setOnClickListener(v -> gesehen());

        box.addView(kopf);
        box.addView(abstand(16));
        box.addView(was);
        box.addView(abstand(12));
        box.addView(wt);
        box.addView(abstand(40));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        box.addView(ok, lp);
        setContentView(box);
    }

    // singleInstance: ein neuer Alarm landet hier, Text und Zeit neu aufbauen
    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        recreate();
    }

    private void gesehen() {
        long t = AlarmService.ringingT;
        Intent ack = new Intent(this, AlarmService.class).setAction(AlarmService.ACTION_ACK).putExtra("t", t);
        try {
            if (Build.VERSION.SDK_INT >= 26) startForegroundService(ack); else startService(ack);
        } catch (Exception e) { AlarmService.quittieren(this, t); }
        if (Build.VERSION.SDK_INT >= 26) {
            KeyguardManager km = (KeyguardManager) getSystemService(KEYGUARD_SERVICE);
            if (km != null) km.requestDismissKeyguard(this, null);
        }
        Intent app = new Intent(this, MainActivity.class).setFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_SINGLE_TOP);
        startActivity(app);
        finish();
    }

    @Override
    public void onBackPressed() { /* nur mit „Gesehen“ schließen */ }

    private TextView text(String s, int sp, boolean fett) {
        TextView v = new TextView(this);
        v.setText(s);
        v.setTextColor(Color.WHITE);
        v.setTextSize(TypedValue.COMPLEX_UNIT_SP, sp);
        v.setGravity(Gravity.CENTER);
        if (fett) v.setTypeface(Typeface.DEFAULT_BOLD);
        return v;
    }

    private android.view.View abstand(int dp) {
        android.view.View v = new android.view.View(this);
        v.setLayoutParams(new LinearLayout.LayoutParams(1, dp(dp)));
        return v;
    }

    private int dp(int v) { return Math.round(v * getResources().getDisplayMetrics().density); }
}
