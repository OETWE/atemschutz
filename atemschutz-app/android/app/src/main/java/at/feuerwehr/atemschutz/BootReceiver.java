package at.feuerwehr.atemschutz;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.os.Build;

/** Startet die Alarm-Bereitschaft nach einem Neustart wieder, wenn sie eingeschaltet war. */
public class BootReceiver extends BroadcastReceiver {
    @Override
    public void onReceive(Context c, Intent intent) {
        String a = intent.getAction();
        if (!Intent.ACTION_BOOT_COMPLETED.equals(a) && !Intent.ACTION_MY_PACKAGE_REPLACED.equals(a)) return;
        if (!AlarmService.prefs(c).getBoolean("enabled", false)) return;
        Intent s = new Intent(c, AlarmService.class).setAction(AlarmService.ACTION_START);
        try {
            if (Build.VERSION.SDK_INT >= 26) c.startForegroundService(s); else c.startService(s);
        } catch (Exception e) { /* wird beim nächsten Öffnen der App gestartet */ }
    }
}
