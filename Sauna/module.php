<?php

declare(strict_types=1);

/*
 * Sauna – Symcon-Gerät für die ESPHome-Saunasteuerung (WEKA-Bus)
 *
 * Empfängt  <Präfix>/state  (JSON mit allen Werten) und verteilt es auf Variablen.
 * Schaltbare Variablen senden Änderungen als JSON an  <Präfix>/set.
 */
class Sauna extends IPSModule
{
    private const DATA_TO_PARENT = '{043EA491-0325-4ADD-8FC2-A30C8EEB4D3F}';

    // ident => [Name, Typ (0 Bool, 1 Integer, 3 String), Profil, schaltbar, Position]
    private const FELDER = [
        'status'           => ['Status',            3, '',              false,  1],
        'ist'              => ['Ist-Temperatur',    1, 'Sauna.Grad',    false,  2],
        'soll'             => ['Solltemperatur',    1, 'Sauna.Soll',    true,   3],
        'dauer'            => ['Dauer',             1, 'Sauna.Dauer',   true,   4],
        'restzeit'         => ['Restzeit',          1, 'Sauna.Minuten', false,  5],
        'laufzeit'         => ['Laufzeit',          1, 'Sauna.Minuten', false,  6],
        'licht'            => ['Licht',             0, '~Switch',       true,   7],
        'aktion'           => ['Aktion',            1, 'Sauna.Aktion',  true,   8],
        'master'           => ['Master-Betrieb',    0, '~Switch',       true,   9],
        'phase'            => ['Phase',             3, '',              false, 10],
        'ofen'             => ['Ofen',              3, '',              false, 11],
        'verdampfer'       => ['Verdampfer',        3, '',              false, 12],
        'verdampfer_heizt' => ['Verdampfer heizt',  0, '~Switch',       false, 13],
        'feuchtestufe'     => ['Feuchtestufe',      1, '',              false, 14],
        'kurzzeit'         => ['Kurzzeit Restzeit', 1, 'Sauna.Minuten', false, 15],
        'start_erlaubt'    => ['Start erlaubt',     0, '~Switch',       false, 16],
        'betriebsstunden'  => ['Betriebsstunden',   1, 'Sauna.Stunden', false, 17],
        'sitzungen'        => ['Sitzungen gesamt',  1, '',              false, 18],
        'fehler'           => ['Busfehler',         1, '',              false, 19],
        'modus'            => ['Modus',             1, 'Sauna.Modus',   true,  20],
        'feuchte_soll'     => ['Feuchte (Soll)',    1, 'Sauna.Feuchte', true,  21],
        'kurzzeit_soll'    => ['Kurzzeitbetrieb',   0, '~Switch',       true,  22],
        'kommunikation'    => ['Kommunikation Ofenmodul', 0, '~Switch', true,  23],
        'pause_s'          => ['Kommunikation angehalten seit', 1, 'Sauna.Sekunden', false, 24],
        'ofen_heizt'       => ['Ofen heizt',        0, '~Switch',       false, 25],
        'strom_quelle'     => ['Stromquelle',       3, '',              false, 26],
        'strom_preis'      => ['Strompreis',        2, 'Sauna.Cent',    false, 27],
        'leistung_w'       => ['Leistung (geschätzt)', 1, 'Sauna.Watt', false, 28],
        'sitzung_kwh'      => ['Energie Sitzung (geschätzt)', 2, 'Sauna.kWh', false, 29],
        'sitzung_eur'      => ['Kosten Sitzung (geschätzt)', 2, 'Sauna.Euro', false, 30],
        'tuer_offen'       => ['Tür offen',         0, '~Window',       false, 31],
        'ampel'            => ['Kostenampel',       1, 'Sauna.Ampel',   false, 32],
        'prognose_eur'     => ['Kostenprognose Sitzung', 2, 'Sauna.Euro', false, 33],
        'prognose_netz'    => ['Prognose Netzanteil', 1, 'Sauna.Prozent', false, 34],
        'prognose_text'    => ['Prognose Hinweis',  3, '',              false, 35],
        'handy_akku'       => ['Wandpanel Akku',    1, 'Sauna.Prozent', false, 36],
        'handy_laedt'      => ['Wandpanel lädt',    0, '~Switch',       false, 37],
        'handy_laden'      => ['Wandpanel soll laden', 0, '~Switch',    false, 38],
        'handy_temp'       => ['Wandpanel Akkutemperatur', 2, '~Temperature', false, 39],
        'handy_heiss'      => ['Wandpanel zu warm', 0, '~Alert',        false, 40],
    ];

    private const MODI = [0 => 'finnisch', 1 => 'bio', 2 => 'dampf'];

    // Werte der Variable "Aktion" (ein Sitzungsstart ist per MQTT bewusst nicht vorgesehen)
    private const AKTIONEN = [1 => 'standby', 2 => 'bereit', 3 => 'beenden', 4 => 'starten'];

    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyString('Topic', 'sauna');
        $this->RegisterPropertyInteger('Ladesteckdose', 0);   // Schaltvariable der Steckdose des Ladepads (0 = keine)
        // Strompreise (ct/kWh) – werden alle 10 Minuten an die Sauna geschickt
        $this->RegisterPropertyFloat('PreisSolar', 8.0);
        $this->RegisterPropertyFloat('PreisBatterie', 8.0);
        $this->RegisterPropertyFloat('PreisNetz', 32.0);
        // automatische Wahl der Quelle (optional)
        $this->RegisterPropertyInteger('VarPV', 0);            // PV-Leistung in W
        $this->RegisterPropertyInteger('PVSchwelle', 9000);    // ab dieser PV-Leistung gilt „Solar“
        $this->RegisterPropertyInteger('VarAkku', 0);          // Akkustand in %
        $this->RegisterPropertyInteger('AkkuSchwelle', 30);    // ab diesem Akkustand gilt „Batterie“
        $this->RegisterTimer('StromTimer', 0, 'SAUNA_StromSenden($_IPS[\'TARGET\']);');
        // Verbindungsüberwachung: der ESP schickt seinen Status mindestens einmal pro Minute
        $this->RegisterPropertyInteger('Timeout', 180);        // Sekunden ohne Status -> „getrennt“
        $this->RegisterTimer('VerbindungTimer', 0, 'SAUNA_VerbindungPruefen($_IPS[\'TARGET\']);');
        $this->RegisterAttributeString('Favoriten', '[{"modus":0,"soll":90,"dauer":60},{"modus":0,"soll":75,"dauer":90},{"modus":1,"soll":60,"dauer":60,"feuchte":3},null]');
        // eigene Kachel in der Kachel-Visualisierung (HTML-SDK)
        $this->SetVisualizationType(1);
    }

    // ---------- Kachel ----------
    public function GetVisualizationTile()
    {
        $html = file_get_contents(__DIR__ . '/module.html');
        return $html . '<script>handleMessage(' . json_encode($this->vollstaendig()) . ');</script>';
    }

    private function vollstaendig(): string
    {
        $d = [];
        foreach (self::FELDER as $ident => $f) {
            $id = @$this->GetIDForIdent($ident);
            if ($id) {
                $d[$ident] = GetValue($id);
            }
        }
        foreach (['strom_quelle', 'phase'] as $k) {   // die Kachel rechnet mit Kleinschreibung
            if (isset($d[$k])) {
                $d[$k] = mb_strtolower((string) $d[$k]);
            }
        }
        $nulls = json_decode($this->GetBuffer('nulls'), true);
        if (is_array($nulls)) {
            foreach ($nulls as $n) {
                $d[$n] = null;
            }
        }
        $d['favoriten'] = $this->favoriten();
        return json_encode($d);
    }

    private function favoriten(): array
    {
        // Favoriten werden im ESP gespeichert (gemeinsam für Symcon, Weboberfläche und Panel)
        $fav = json_decode($this->GetBuffer('favoriten'), true);
        if (!is_array($fav)) {
            $fav = [];
        }
        while (count($fav) < 4) {
            $fav[] = null;
        }
        return array_slice($fav, 0, 4);
    }

    private function kachelAktualisieren()
    {
        $this->UpdateVisualizationValue($this->vollstaendig());
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->profile();

        foreach (self::FELDER as $ident => $f) {
            switch ($f[1]) {
                case 0: $this->RegisterVariableBoolean($ident, $f[0], $f[2], $f[4]); break;
                case 1: $this->RegisterVariableInteger($ident, $f[0], $f[2], $f[4]); break;
                case 2: $this->RegisterVariableFloat($ident, $f[0], $f[2], $f[4]); break;
                default: $this->RegisterVariableString($ident, $f[0], $f[2], $f[4]);
            }
            if ($f[3]) {
                $this->EnableAction($ident);
            } else {
                $this->DisableAction($ident);
            }
        }

        // Strom-Quelle: Automatisch (nach PV/Akku, sonst Netz) oder fest gewählt
        if (!IPS_VariableProfileExists('Sauna.Quelle')) {
            IPS_CreateVariableProfile('Sauna.Quelle', 1);
        }
        IPS_SetVariableProfileIcon('Sauna.Quelle', 'Electricity');
        foreach ([0 => 'Automatisch', 1 => 'Solar', 2 => 'Batterie', 3 => 'Netz'] as $w => $t) {
            IPS_SetVariableProfileAssociation('Sauna.Quelle', $w, $t, '', -1);
        }
        $this->RegisterVariableInteger('quelle_wahl', 'Strom-Quelle', 'Sauna.Quelle', 45);
        $this->EnableAction('quelle_wahl');
        $this->SetTimerInterval('StromTimer', 600 * 1000);

        // Verbindung zum ESP (wird bei jedem Status auf „verbunden“ gesetzt, nach Timeout auf „getrennt“)
        if (!IPS_VariableProfileExists('Sauna.Verbindung')) {
            IPS_CreateVariableProfile('Sauna.Verbindung', 0);
        }
        IPS_SetVariableProfileIcon('Sauna.Verbindung', 'Network');
        IPS_SetVariableProfileAssociation('Sauna.Verbindung', false, 'getrennt', '', 0xE04030);
        IPS_SetVariableProfileAssociation('Sauna.Verbindung', true, 'verbunden', '', 0x30A050);
        $this->RegisterVariableBoolean('verbindung', 'Verbindung', 'Sauna.Verbindung', 46);
        if ($this->GetBuffer('lastRx') === '') {
            $this->SetBuffer('lastRx', (string) time());   // nach dem Start erst die Frist abwarten
        }
        $this->SetTimerInterval('VerbindungTimer', 30 * 1000);

        // nur Nachrichten zu unserem Präfix empfangen (Schrägstrich ggf. als \/ maskiert)
        $prefix = preg_quote(trim($this->ReadPropertyString('Topic'), '/'));
        $this->SetReceiveDataFilter('.*"Topic":"' . $prefix . '(\\\\)?\/state".*');
    }

    // ---------- Status von der Sauna ----------
    public function ReceiveData($JSONString)
    {
        $data = json_decode($JSONString, true);
        if (!is_array($data) || !isset($data['Topic'], $data['Payload'])) {
            return '';
        }
        if ($data['Topic'] !== $this->topic('state')) {
            return '';
        }

        $payload = (string) $data['Payload'];
        // Symcon liefert MQTT-Nutzdaten teils doppelt UTF-8-kodiert ("Â·" statt "·") – zurückwandeln
        $alt = mb_convert_encoding($payload, 'ISO-8859-1', 'UTF-8');
        $doppelt = preg_match('/[\x{00C2}-\x{00F4}][\x{0080}-\x{00BF}]/u', $payload) === 1;
        if ($doppelt && $alt !== $payload && mb_check_encoding($alt, 'UTF-8') && is_array(json_decode($alt, true))) {
            $payload = $alt;
            $this->SetBuffer('utf8fix', '1');
        }
        $werte = json_decode($payload, true);

        // manche Symcon-Versionen liefern die Nutzdaten hex-kodiert
        if (!is_array($werte) && ctype_xdigit($payload) && strlen($payload) % 2 == 0) {
            $werte = json_decode((string) hex2bin($payload), true);
            if (is_array($werte)) {
                $this->SetBuffer('hex', '1');
            }
        }
        // ... oder mit falscher Zeichenkodierung
        if (!is_array($werte)) {
            $werte = json_decode(mb_convert_encoding($payload, 'UTF-8', 'ISO-8859-1'), true);
        }
        if (!is_array($werte)) {
            $this->SendDebug('Empfang', 'Kein gültiges JSON: ' . $payload, 0);
            return '';
        }
        $this->SendDebug('Empfang', json_encode($werte), 0);
        $this->SetBuffer('lastRx', (string) time());
        if (!$this->GetValue('verbindung')) {
            $this->SetValue('verbindung', true);
            $this->LogMessage('Sauna: Verbindung zum ESP wieder da', KL_NOTIFY);
        }
        if (isset($werte['favoriten']) && is_array($werte['favoriten'])) {
            $this->SetBuffer('favoriten', json_encode($werte['favoriten']));
        }

        $nulls = [];
        foreach (self::FELDER as $ident => $f) {
            if ($ident == 'aktion' || !array_key_exists($ident, $werte)) {
                continue;
            }
            if ($werte[$ident] === null) {
                $nulls[] = $ident;   // Variable behält den letzten Wert, die Kachel zeigt aber "kein Messwert"
                continue;
            }
            if ($ident == 'modus') {
                $m = array_search((string) $werte[$ident], self::MODI, true);
                if ($m === false) {
                    continue;
                }
                $v = (int) $m;
            } else {
                switch ($f[1]) {
                    case 0: $v = (bool) $werte[$ident]; break;
                    case 1: $v = (int) $werte[$ident]; break;
                    case 2: $v = (float) $werte[$ident]; break;
                    default: $v = (string) $werte[$ident];
                }
                if ($ident == 'phase') {
                    $v = mb_strtoupper(mb_substr($v, 0, 1)) . mb_substr($v, 1);   // Anzeige groß
                }
                if ($ident == 'strom_quelle') {
                    $v = ['solar' => 'Solar', 'batterie' => 'Batterie', 'netz' => 'Netz', 'mix' => 'Mix'][$v] ?? ucfirst($v);   // Anzeige groß
                }
            }
            if ($this->GetValue($ident) !== $v) {
                $this->SetValue($ident, $v);
            }
        }
        $this->SetBuffer('nulls', json_encode($nulls));
        $this->ladepadSchalten($werte);
        $this->kachelAktualisieren();
        return '';
    }

    // ---------- Bedienung in Symcon ----------
    public function RequestAction($Ident, $Value)
    {
        // Favoriten (von der Kachel): werden an den ESP weitergegeben
        if ($Ident == 'fav_apply') {
            $this->senden(['fav_apply' => (int) $Value]);
            return;
        }
        if ($Ident == 'fav_set') {
            $neu = json_decode((string) $Value, true);
            if (is_array($neu) && isset($neu['slot'], $neu['soll'], $neu['dauer'])) {
                $this->senden(['fav_set' => [
                    'slot' => (int) $neu['slot'], 'modus' => (int) ($neu['modus'] ?? 0), 'soll' => (int) $neu['soll'],
                    'dauer' => (int) $neu['dauer'], 'feuchte' => (int) ($neu['feuchte'] ?? 5)]]);
            }
            return;
        }
        if ($Ident == 'quelle_wahl') {
            $this->SetValue('quelle_wahl', (int) $Value);
            $this->StromSenden();
            return;
        }
        if (!isset(self::FELDER[$Ident]) || !self::FELDER[$Ident][3]) {
            throw new Exception('Variable ist nicht schaltbar: ' . $Ident);
        }
        switch ($Ident) {
            case 'aktion':
                if (!isset(self::AKTIONEN[$Value])) {
                    return;
                }
                $this->senden(['aktion' => self::AKTIONEN[$Value]]);
                $this->SetValue('aktion', 0);   // Aktion ist ein Taster
                return;
            case 'modus':
                if (!isset(self::MODI[(int) $Value])) {
                    return;
                }
                $this->senden(['modus' => self::MODI[(int) $Value]]);
                break;
            case 'licht':
            case 'master':
            case 'kurzzeit_soll':
            case 'kommunikation':
                $this->senden([$Ident => (bool) $Value]);
                break;
            default:
                $this->senden([$Ident => (int) $Value]);
        }
        // Die Variable selbst wird erst durch die Rückmeldung der Sauna gesetzt,
        // so zeigt Symcon immer den tatsächlichen Zustand.
    }

    // Öffentliche Funktionen für Skripte, z. B. SAUNA_Licht(12345, true);
    public function Licht(bool $An)
    {
        $this->senden(['licht' => $An]);
    }

    public function Solltemperatur(int $Grad)
    {
        $this->senden(['soll' => $Grad]);
    }

    // Stromdaten für die Kostenanzeige, z. B. aus der PV-Steuerung:
    // SAUNA_Strom(12345, 'solar', 0.0);   Quelle: solar, batterie, netz oder mix; Preis in ct/kWh
    public function Strom(string $Quelle, float $PreisCent)
    {
        $this->senden(['strom_quelle' => $Quelle, 'strom_preis' => $PreisCent]);
    }

    // Aktuelle Quelle bestimmen und Preis an die Sauna schicken (Timer alle 10 min, oder von Hand)
    public function StromSenden()
    {
        $wahl = (int) @$this->GetValue('quelle_wahl');
        $quelle = [1 => 'solar', 2 => 'batterie', 3 => 'netz'][$wahl] ?? '';
        if ($quelle === '') {
            $quelle = 'netz';
            $pv = $this->ReadPropertyInteger('VarPV');
            $akku = $this->ReadPropertyInteger('VarAkku');
            if ($pv > 0 && IPS_VariableExists($pv) && GetValue($pv) >= $this->ReadPropertyInteger('PVSchwelle')) {
                $quelle = 'solar';
            } elseif ($akku > 0 && IPS_VariableExists($akku) && GetValue($akku) >= $this->ReadPropertyInteger('AkkuSchwelle')) {
                $quelle = 'batterie';
            }
        }
        $preis = ['solar' => 'PreisSolar', 'batterie' => 'PreisBatterie', 'netz' => 'PreisNetz'][$quelle];
        if (!$this->HasActiveParent()) {
            return;
        }
        $this->senden(['strom_quelle' => $quelle, 'strom_preis' => round($this->ReadPropertyFloat($preis), 2)]);
    }

    // Kostenprognose (aus dem Prognose-Skript): Ampel 0 (grün) … 100 (rot)
    public function VerbindungPruefen()
    {
        $seit = time() - (int) $this->GetBuffer('lastRx');
        if ($seit > max(90, $this->ReadPropertyInteger('Timeout')) && $this->GetValue('verbindung')) {
            $this->SetValue('verbindung', false);
            $this->LogMessage('Sauna: seit ' . $seit . ' s kein Status vom ESP – Verbindung getrennt', KL_WARNING);
        }
    }

    public function Prognose(int $Ampel, float $KostenEur, int $NetzProzent, string $Hinweis)
    {
        $this->senden(['ampel' => max(0, min(100, $Ampel)), 'prognose_eur' => round($KostenEur, 2),
                       'prognose_netz' => max(0, min(100, $NetzProzent)), 'prognose_text' => mb_substr($Hinweis, 0, 60)]);
    }

    // Start (wirkt nur, wenn am Panel an der Sauna der Fernstart freigegeben wurde)
    public function Starten()
    {
        $this->senden(['aktion' => 'starten']);
    }

    public function Beenden()
    {
        $this->senden(['aktion' => 'beenden']);
    }

    // ---------- intern ----------
    // Steckdose des Ladepads nach der 20/80-%-Schaltung des ESP schalten (nur bei Änderung)
    private function ladepadSchalten(array $werte)
    {
        $id = $this->ReadPropertyInteger('Ladesteckdose');
        if ($id <= 0 || !IPS_VariableExists($id) || !array_key_exists('handy_laden', $werte) || !is_bool($werte['handy_laden'])) {
            return;
        }
        $soll = $werte['handy_laden'];
        if ((bool) GetValue($id) !== $soll) {
            $this->SendDebug('Ladepad', $soll ? 'einschalten' : 'ausschalten', 0);
            @RequestAction($id, $soll);
        }
    }

    private function topic(string $suffix): string
    {
        return trim($this->ReadPropertyString('Topic'), '/') . '/' . $suffix;
    }

    private function senden(array $befehl)
    {
        $payload = json_encode($befehl, JSON_UNESCAPED_UNICODE);
        $this->SendDebug('Senden', $payload, 0);
        // Gegenrichtung: kodiert Symcon beim Senden ebenfalls doppelt, hier vorab ausgleichen
        if ($this->GetBuffer('utf8fix') == '1') {
            $payload = mb_convert_encoding($payload, 'ISO-8859-1', 'UTF-8');
        }
        if ($this->GetBuffer('hex') == '1') {
            $payload = bin2hex($payload);
        }
        $data = [
            'DataID'           => self::DATA_TO_PARENT,
            'PacketType'       => 3,
            'QualityOfService' => 0,
            'Retain'           => false,
            'Topic'            => $this->topic('set'),
            'Payload'          => $payload,
        ];
        $this->SendDataToParent(json_encode($data, JSON_UNESCAPED_SLASHES));
    }

    private function profile()
    {
        $p = [
            // Name => [Min, Max, Schritt, Suffix, Icon]
            'Sauna.Grad'    => [0, 120, 1, ' °C', 'Temperature'],
            'Sauna.Soll'    => [30, 110, 1, ' °C', 'Temperature'],
            'Sauna.Dauer'   => [5, 240, 5, ' min', 'Clock'],
            'Sauna.Minuten' => [0, 600, 1, ' min', 'Clock'],
            'Sauna.Stunden' => [0, 100000, 1, ' h', 'Clock'],
        ];
        foreach ($p as $name => $c) {
            if (!IPS_VariableProfileExists($name)) {
                IPS_CreateVariableProfile($name, 1);
            }
            IPS_SetVariableProfileValues($name, $c[0], $c[1], $c[2]);
            IPS_SetVariableProfileText($name, '', $c[3]);
            IPS_SetVariableProfileIcon($name, $c[4]);
        }
        foreach (['Sauna.Feuchte' => [1, 10, 1, '', 'Drops'], 'Sauna.Sekunden' => [0, 100000, 1, ' s', 'Clock']] as $name => $c) {
            if (!IPS_VariableProfileExists($name)) {
                IPS_CreateVariableProfile($name, 1);
            }
            IPS_SetVariableProfileValues($name, $c[0], $c[1], $c[2]);
            IPS_SetVariableProfileText($name, '', $c[3]);
            IPS_SetVariableProfileIcon($name, $c[4]);
        }
        foreach (['Sauna.Cent' => [' ct/kWh', 1], 'Sauna.kWh' => [' kWh', 2], 'Sauna.Euro' => [' €', 2]] as $name => $c) {
            if (!IPS_VariableProfileExists($name)) {
                IPS_CreateVariableProfile($name, 2);
            }
            IPS_SetVariableProfileText($name, '', $c[0]);
            IPS_SetVariableProfileDigits($name, $c[1]);
        }
        foreach (['Sauna.Ampel' => ' %', 'Sauna.Prozent' => ' %'] as $name => $suf) {
            if (!IPS_VariableProfileExists($name)) {
                IPS_CreateVariableProfile($name, 1);
            }
            IPS_SetVariableProfileValues($name, 0, 100, 1);
            IPS_SetVariableProfileText($name, '', $suf);
        }
        if (!IPS_VariableProfileExists('Sauna.Watt')) {
            IPS_CreateVariableProfile('Sauna.Watt', 1);
        }
        IPS_SetVariableProfileText('Sauna.Watt', '', ' W');
        if (!IPS_VariableProfileExists('Sauna.Modus')) {
            IPS_CreateVariableProfile('Sauna.Modus', 1);
        }
        IPS_SetVariableProfileAssociation('Sauna.Modus', 0, 'Finnisch', '', -1);
        IPS_SetVariableProfileAssociation('Sauna.Modus', 1, 'Bio', '', -1);
        IPS_SetVariableProfileAssociation('Sauna.Modus', 2, 'Dampf', '', -1);
        if (!IPS_VariableProfileExists('Sauna.Aktion')) {
            IPS_CreateVariableProfile('Sauna.Aktion', 1);
        }
        IPS_SetVariableProfileAssociation('Sauna.Aktion', 0, '–', '', -1);
        IPS_SetVariableProfileAssociation('Sauna.Aktion', 1, 'Standby', '', -1);
        IPS_SetVariableProfileAssociation('Sauna.Aktion', 2, 'Bereit', '', -1);
        IPS_SetVariableProfileAssociation('Sauna.Aktion', 3, 'Beenden', '', 0xE0703A);
        IPS_SetVariableProfileAssociation('Sauna.Aktion', 4, 'Starten (nur mit Freigabe)', '', -1);
    }
}
