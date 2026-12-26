<?php
// Sauna-Messung exportieren: schreibt die archivierten Werte einer Sitzung als CSV-Datei.
// Ergebnis: <Symcon>/user/sauna_messung.csv, abrufbar unter http://<SymBox-IP>:3777/user/sauna_messung.csv
// Voraussetzung: Bei allen Variablen unten ist das Archiv (Logging) aktiviert.

// ---- Einstellungen ----
$von = '2026-12-27 15:00';   // Beginn: etwas vor dem Einschalten der Sauna
$bis = '2026-12-27 18:00';   // Ende: etwas nach dem Ausschalten
$leistung  = 25285;           // aktueller Verbrauch (Leistung)
$zaehler   = 38243;           // Zählerstand (Energie)

// ---- ab hier nichts ändern ----
$archiv = IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}')[0];
$sauna  = IPS_GetInstanceListByModuleID('{0B02A3DF-EAD3-46AE-B8F8-C6111692358D}')[0];

$variablen = ['leistung' => $leistung, 'zaehler' => $zaehler];
foreach (['ist', 'soll', 'phase', 'ofen_heizt', 'modus', 'tuer_offen', 'leistung_w', 'sitzung_kwh'] as $ident) {
    $id = @IPS_GetObjectIDByIdent($ident, $sauna);
    if ($id) {
        $variablen[$ident] = $id;
    }
}

$t0 = strtotime($von);
$t1 = strtotime($bis);
$zeilen = [];
foreach ($variablen as $name => $id) {
    if (!AC_GetLoggingStatus($archiv, $id)) {
        echo "Hinweis: Archiv für $name ($id) ist nicht aktiviert\n";
        continue;
    }
    // Startwert (letzter Wert vor Beginn), dann alle Änderungen im Zeitraum
    $vorher = AC_GetLoggedValues($archiv, $id, 0, $t0, 1);
    foreach ($vorher as $w) {
        $zeilen[] = [$t0, $name, $w['Value']];
    }
    $ende = $t1;
    $anzahl = 0;
    do {   // in Blöcken von 10000 holen (neueste zuerst)
        $werte = AC_GetLoggedValues($archiv, $id, $t0, $ende, 10000);
        foreach ($werte as $w) {
            $zeilen[] = [$w['TimeStamp'], $name, $w['Value']];
        }
        $anzahl += count($werte);
        if (count($werte) < 10000) {
            break;
        }
        $ende = end($werte)['TimeStamp'] - 1;
    } while (true);
    echo "$name ($id): $anzahl Werte\n";
}

usort($zeilen, function ($a, $b) { return $a[0] <=> $b[0]; });
$datei = IPS_GetKernelDir() . 'user' . DIRECTORY_SEPARATOR . 'sauna_messung.csv';
$f = fopen($datei, 'w');
fputcsv($f, ['zeit', 'zeitstempel', 'variable', 'wert'], ';');
foreach ($zeilen as $z) {
    $wert = is_bool($z[2]) ? (int) $z[2] : $z[2];
    fputcsv($f, [date('Y-m-d H:i:s', $z[0]), $z[0], $z[1], $wert], ';');
}
fclose($f);
echo count($zeilen) . " Zeilen geschrieben: $datei\n";
echo "Download: http://<SymBox-IP>:3777/user/sauna_messung.csv\n";
