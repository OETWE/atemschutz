package at.feuerwehr.atemschutz;

import android.os.Bundle;

import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {
    @Override
    public void onCreate(Bundle savedInstanceState) {
        registerPlugin(AsuAlarmPlugin.class);
        super.onCreate(savedInstanceState);
    }
}
