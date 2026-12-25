<?php
/*
 * Sauna – Kostenprognose für IP-Symcon
 *
 * Schätzt, was eine Saunasitzung kosten würde, wenn man JETZT startet, und schickt
 * das Ergebnis als Ampel (0 = grün/sehr günstig … 100 = rot/teuer) an die Sauna.
 * Berücksichtigt: aktuelle PV-Leistung, PV-Prognose heute/morgen, Akkustand,
 * Hausverbrauch (inkl. Heizbedarf nach Außentemperatur) und die Saunaeinstellungen.
 *
 * Einrichtung:
 *   1. Unten die IDs eurer Variablen eintragen (0 = nicht vorhanden, dann wird ein
 *      Ersatzwert genommen).
 *   2. Parameter (Preise, Akkugröße, Verbrauch) anpassen.
 *   3. Skript einmal ausführen: legt einen 10-Minuten-Timer an und rechnet sofort.
 */

// ---------- Variablen-IDs ----------
$SAUNA            = 0;   // ID der Instanz "Sauna" (Modul)
$PV_LEISTUNG_W    = 0;   // aktuelle PV-Leistung in W
$HAUS_LEISTUNG_W  = 0;   // aktueller Hausverbrauch in W (ohne Sauna); 0 = Schätzung
$PV_REST_HEUTE    = 0;   // PV-Prognose: Rest von heute in kWh
$PV_MORGEN        = 0;   // PV-Prognose: morgen gesamt in kWh
$AKKU_SOC         = 0;   // Akku-Ladestand in %
$AUSSEN_TEMP      = 0;   // Außentemperatur in °C

// ---------- Parameter ----------
$NETZPREIS_CT     = 32.0;  // Bezugspreis ct/kWh
$EINSPEISUNG_CT   = 8.0;   // Einspeisevergütung ct/kWh (entgangener Erlös, wenn man Solarstrom selbst nutzt)
$AKKU_KWH         = 10.0;  // nutzbare Akkukapazität
$AKKU_RESERVE     = 10;    // % Reserve, die nicht angetastet wird
$HAUS_GRUND_KW    = 0.4;   // Grundlast des Hauses ohne Heizung
$HEIZ_KW_PRO_K    = 0.0;   // elektrische Heizung (z. B. Wärmepumpe): kW je Kelvin unter 15 °C, sonst 0
$OFEN_KW          = 9.0;   // Nennleistung Ofen
$VERDAMPFER_KW    = 2.0;   // Nennleistung Verdampfer
$AUFHEIZ_KWH_PRO_K = 0.08; // Energie zum Aufheizen der Kabine je Kelvin (später an echten Sitzungen eichen)
$HALTEN_KW_BEI_85 = 3.0;   // mittlere Leistung zum Halten von 85 °C

// ---------- Hilfsfunktionen ----------
function wert($id, $ersatz) { return ($id > 0 && IPS_VariableExists($id)) ? GetValue($id) : $ersatz; }
function saunaWert($sauna, $ident, $ersatz) {
    $id = @IPS_GetObjectIDByIdent($ident, $sauna);
    return ($id !== false) ? GetValue($id) : $ersatz;
}

if ($_IPS['SENDER'] == 'Execute') {
    IPS_SetScriptTimer($_IPS['SELF'], 600);   // alle 10 Minuten neu rechnen
}
if ($SAUNA == 0) { echo "Bitte die ID der Sauna-Instanz eintragen."; return; }

// ---------- Eingangswerte ----------
$pv_kw     = wert($PV_LEISTUNG_W, 0) / 1000;
$aussen    = wert($AUSSEN_TEMP, 10);
$heiz_kw   = $HEIZ_KW_PRO_K * max(0, 15 - $aussen);
$haus_kw   = $HAUS_LEISTUNG_W > 0 ? wert($HAUS_LEISTUNG_W, 0) / 1000 : $HAUS_GRUND_KW + $heiz_kw;
$pv_rest   = wert($PV_REST_HEUTE, $pv_kw * 2);
$pv_morgen = wert($PV_MORGEN, 10);
$soc       = wert($AKKU_SOC, 0);

$soll   = saunaWert($SAUNA, 'soll', 80);
$dauer  = saunaWert($SAUNA, 'dauer', 90) / 60;            // h
$modus  = saunaWert($SAUNA, 'modus', 0);                  // 0 finnisch, 1 bio, 2 dampf
$stufe  = saunaWert($SAUNA, 'feuchte_soll', 5);
$kabine = saunaWert($SAUNA, 'ist', 0);
if ($kabine <= 0) $kabine = 20;                           // ohne Messwert: Raumtemperatur annehmen

// ---------- Energiebedarf der Sitzung ----------
$e_auf    = $modus == 2 ? 0 : max(0, $soll - $kabine) * $AUFHEIZ_KWH_PRO_K;
$e_halten = $modus == 2 ? 0 : $HALTEN_KW_BEI_85 * max(0, $soll - 20) / 65 * $dauer;
$e_dampf  = $modus == 0 ? 0 : $VERDAMPFER_KW * ($stufe / 10) * 0.6 * $dauer;   // grobe Einschaltquote
$e_sauna  = $e_auf + $e_halten + $e_dampf;
$fenster  = ($e_auf / $OFEN_KW) + $dauer;                 // Zeitraum von jetzt bis Sitzungsende in h

// ---------- Kostenfreie bzw. günstige Energie ----------
// PV-Überschuss im Zeitfenster, begrenzt durch den Rest der heutigen Prognose abzüglich Hausverbrauch
$haus_rest_heute = $haus_kw * max(0, 20 - (int) date('G'));   // grob bis 20 Uhr
$pv_frei = min(max(0, $pv_kw - $haus_kw) * $fenster, max(0, $pv_rest - $haus_rest_heute));

// Akku: nutzbar über der Reserve, abzüglich dessen, was das Haus bis morgen früh braucht
$std_bis_morgen = (24 - (int) date('G') + 8) % 24;
$akku_nutzbar   = $AKKU_KWH * max(0, $soc - $AKKU_RESERVE) / 100;
$akku_frei      = max(0, $akku_nutzbar - $haus_kw * max(0, $std_bis_morgen - $fenster));

// Wert des Akkustroms: Wird er morgen von der Sonne wieder voll, kostet er nur die
// entgangene Einspeisung; sonst muss das Fehlende morgen aus dem Netz kommen.
$bedarf_morgen = $AKKU_KWH + ($HAUS_GRUND_KW + $heiz_kw) * 12;
$sonnig_morgen = max(0, min(1, $pv_morgen / max(1, $bedarf_morgen)));
$akku_ct       = $sonnig_morgen * $EINSPEISUNG_CT + (1 - $sonnig_morgen) * $NETZPREIS_CT;

// ---------- Aufteilung und Kosten ----------
$aus_pv   = min($e_sauna, $pv_frei);
$aus_akku = min($e_sauna - $aus_pv, $akku_frei);
$aus_netz = max(0, $e_sauna - $aus_pv - $aus_akku);
$kosten   = ($aus_pv * $EINSPEISUNG_CT + $aus_akku * $akku_ct + $aus_netz * $NETZPREIS_CT) / 100;

$ct_mittel = $e_sauna > 0 ? $kosten * 100 / $e_sauna : $EINSPEISUNG_CT;
$ampel     = (int) round(100 * ($ct_mittel - $EINSPEISUNG_CT) / max(1, $NETZPREIS_CT - $EINSPEISUNG_CT));
$ampel     = max(0, min(100, $ampel));
$netz_proz = $e_sauna > 0 ? (int) round(100 * $aus_netz / $e_sauna) : 0;

if ($aus_netz < 0.1)             $hinweis = $aus_akku > 0.1 ? 'Sonne und Akku reichen' : 'Sonne reicht';
elseif ($netz_proz < 50)         $hinweis = $netz_proz . ' % aus dem Netz';
else                             $hinweis = 'überwiegend Netzstrom';

SAUNA_Prognose($SAUNA, $ampel, $kosten, $netz_proz, $hinweis);

if ($_IPS['SENDER'] == 'Execute') {
    printf("Bedarf %.1f kWh (Aufheizen %.1f, Halten %.1f, Dampf %.1f)\nPV %.1f, Akku %.1f, Netz %.1f kWh\nKosten %.2f EUR, Ampel %d, Netz %d %%\n",
        $e_sauna, $e_auf, $e_halten, $e_dampf, $aus_pv, $aus_akku, $aus_netz, $kosten, $ampel, $netz_proz);
}
