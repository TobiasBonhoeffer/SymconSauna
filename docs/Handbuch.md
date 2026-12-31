# Sauna-Steuerung – Handbuch

Stand: 31.12.2026 · Tobias Bonhoeffer

## Überblick

Ein XIAO ESP32-C3 ersetzt das WEKA-Bedienteil MS\_BE1: Er ist Busmaster auf dem RS-485-Bus der KLSA-Module und steuert Ofen und Verdampfer für Finnische Sauna, Biosauna und Dampfbad. Bedient wird über eine eigene Weboberfläche (am Wandpanel, im Browser) und über Symcon per MQTT. Das alte Bedienteil bleibt als Rückfallebene erhalten und kann jederzeit wieder angesteckt werden; der ESP läuft dann nur mithörend.

| Teil | Aufgabe |
| --- | --- |
| Ofenmodul MS\_OS1 (Adresse 0x84) | 400 V, Ofen 9 kW, Licht max. 300 W, Kabinentemperatur |
| Verdampfermodul MS\_VD1 (Adresse 0x88) | Verdampfer 2 kW, Feuchtestufe, Kurzzeitbetrieb |
| Bedienteil MS\_BE1 (alt) | bisheriger Busmaster; nur noch Reserve |
| XIAO ESP32-C3 + RS-485-Modul | neuer Busmaster, Webserver, MQTT, Sicherheitslogik |
| Reed-Türkontakt | hebt die Fernstart-Freigabe auf, sobald die Tür geöffnet wird |
| Xiaomi Mi 9 mit Fully Kiosk | Wandpanel an der Sauna, einziges Gerät, das den Fernstart freigeben darf |
| IP-Symcon (Modul „Sauna“) | Kachel mit derselben Oberfläche, Kostenprognose, Automationen |
| 3D-gedrucktes Frontpanel, Ladebrücke, Andruckleisten | Einbau des Handys mit kabellosem Ladepad |

Grundsätze der Sicherheit: Ein Start ist nur möglich, wenn am Panel an der Sauna der Fernstart freigegeben wurde und die Tür seither zu ist. Jede Sitzung hat eine Höchstdauer (einstellbar, absolut 4 h). Zusätzlich schalten die WEKA-Module die Heizung selbst ab, wenn etwa 6 s lang kein Master mehr spricht.

## Hardware und Verdrahtung

Der Bus läuft über RJ-22-Kabel (4 Adern). Gemessen wurde diese Belegung:

| Ader | Bedeutung |
| --- | --- |
| Gelb | GND |
| Grün | A (+) |
| Braun | B (−) |
| Weiß | Versorgung vom Ofenmodul, ca. 15 V |

Anschluss des ESP (aktueller Aufbau mit umgebautem MAX485-Modul):

| XIAO-Pin | Funktion |
| --- | --- |
| D7 / GPIO20 | UART RX (vom Empfänger RO) |
| D3 / GPIO5 | UART TX (an Sender DI) |
| D2 / GPIO4 | Richtung DE/RE: High = senden, Low = hören; 10 kΩ nach GND, damit der ESP beim Booten nie sendet |
| D1 / GPIO3 | Reed-Türkontakt gegen GND, interner Pull-up (offen oder Kabelbruch = „Tür offen“) |
| D9 / GPIO9 | BOOT-Taste, im Werkzeugmodus als Marker im Log |
| 3V3 / GND | Versorgung des RS-485-Moduls; GND mit Bus-GND (gelb) verbunden |

Die 15 V auf der weißen Ader sind bisher unbeschaltet; der ESP wird per USB versorgt.

### Adapterplatine

Alles sitzt auf einer Platine, durchgeschleift im Bus: zwei RJ-22-Buchsen (Kontakte 1:1 parallel), das Waveshare RS485 Board (3,3 V, SP3485), ein fertiges Step-down-Modul, das aus den 15 V der weißen Ader 5 V für den XIAO macht, der XIAO selbst und eine Klemme für den Reed-Kontakt. So kann das alte Bedienteil an die zweite Buchse, ohne etwas umzuverdrahten. Der Schaltplan liegt im Repository unter `docs/platine/adapterplatine_schaltplan.svg`.

| Teil | Wert / Typ |
| --- | --- |
| J1, J2 | RJ-22-Buchsen (4P4C) |
| J3 | Schraubklemme 2-polig für den Türkontakt |
| F1 | selbstrückstellende Sicherung (PTC) 200 mA, vor dem Step-down-Modul |
| D1, D2 | SS14: D1 gegen Verpolung, D2 zwischen Step-down-Ausgang und XIAO-5V (kein Rückspeisen von USB) |
| U1 | Step-down-Modul, vor dem ersten Anschließen auf 5,0 V einstellen |
| U2 | Waveshare RS485 Board (3,3 V): VCC→3V3, GND→GND, RO→D7, DI→D3, RSE→D2; Bus an die Schraubklemme (links B, rechts A), nicht an die RJ11-Buchse |
| R1 | 120 Ω, sitzt auf dem Waveshare-Board und ist immer aktiv (gemessen: A–B ≈ 120 Ω ohne Brücke an der Stiftleiste „B · A“) |
| R2, R3 | 680 Ω Ruhepegel (Bias) über S1-2 und S1-3; im Master-Betrieb nötig, weil das Waveshare-Board keine Bias-Widerstände hat |
| R4 | 2,2 kΩ von RSE nach GND (Empfang beim Booten) |
| R5, R6, C4 | 10 kΩ Pull-up, 1 kΩ in Reihe, 100 nF: Entstörung des Türkontakts |
| S1 | 4-fach-DIP-Schalter; S1-1 mit zwei Drähten an die Stiftleiste „B · A“ des Waveshare-Boards (siehe Hinweis unten: S1-1 aus lassen) |
| D3 | SM712 (TVS für A/B, optional) |

| Schalter | Funktion | Ein, wenn … |
| --- | --- | --- |
| 1 | ursprünglich: Abschluss 120 Ω schalten | **nie – immer AUS lassen.** Der 120 Ω ist auf dem Modul fest aktiv; mit S1-1 EIN wurden zwischen A und B ≈ 1 Ω gemessen und das Senden schlug fehl. Noch nicht endgültig geklärt, ob S1-1 den Bus wirklich kurzschließt (Gegentest steht aus) |
| 2 + 3 | Ruhepegel (Bias): A über 680 Ω nach 3,3 V, B über 680 Ω nach GND | **im Master-Betrieb immer EIN**, beide gemeinsam |
| 4 | „Nur mithören“: zieht D10 / GPIO10 nach GND | ohne Wirkung, in der Firmware noch nicht umgesetzt (stattdessen „Master-Betrieb“ ausschalten) |

Dazu gehört (Stand 31.12.2026, getestet): S1-1 AUS, S1-2 EIN, S1-3 EIN, S1-4 egal. Mit angeschlossenem altem Bedienteil stören S1-2/S1-3 nicht (Mithören funktioniert); der ESP muss dann im Mithörmodus sein (Master-Betrieb aus).

Hinweise zum Bau:

- Beide Buchsen gleich herum bestücken; Adernfarben vor dem ersten Einstecken mit dem Multimeter prüfen (15 V zwischen Weiß und Gelb).
- Am Waveshare-Board nichts auslöten. Anders als zuerst aus dem Waveshare-Schaltplan gelesen, ist der 120 Ω auf dem Board **fest aktiv** (A–B ≈ 120 Ω ohne Brücke). Die Stiftleiste „B · A“ bzw. S1-1 schaltet ihn nicht zu; mit S1-1 EIN wurden ≈ 1 Ω zwischen A und B gemessen. Ob das wirklich ein Kurzschluss des Busses ist, ist noch nicht endgültig geklärt; bis dahin S1-1 immer aus lassen (oder die Drähte zur Stiftleiste abkneifen).
- Prüfen ohne Strom: A–B ≈ 120 Ω (S1-1 aus); mit eingestecktem Bus und Bedienteil bzw. Ofenmodul entsprechend weniger (zwei Abschlüsse parallel ≈ 60 Ω).
- Bias-Widerstände hat das Waveshare-Board keine. Ohne Ruhepegel liegt der Bus zwischen den Bytes bei ≈ 0 V Differenz; dann quittiert das Ofenmodul Rahmen mit 1A (Abbruch) und der ESP liest Störbytes (FE, FC, FF). Das alte Bedienteil bringt eigene Bias-Widerstände mit, deshalb tritt das nur auf, wenn der ESP allein Master ist. S1-2 und S1-3 daher im Master-Betrieb immer einschalten.
- Modulpins vor dem ersten Einschalten nachmessen: VCC → 3V3, GND → GND, RO → D7, DI → D3, RSE → D2. Um einen Pin versetzt gesteckt, bricht die 3,3-V-Versorgung ein und der ESP startet ständig neu.
- Step-down-Modul vor dem ersten Anschluss des XIAO auf 5,0 V einstellen; viele kommen mit 12 V oder mehr.
- Stromaufnahme aus den 15 V etwa 40–60 mA. Einmal prüfen, dass die Spannung mit altem Bedienteil und ESP stabil bleibt.
- Schalter 4 („nur mithören“, D10) braucht noch eine kleine Firmware-Änderung.

## Der WEKA/KLSA-Bus

WEKA und Klein Elektronik geben das Protokoll nicht heraus; alles hier stammt aus eigenen Mitschnitten des Bedienteils. Der Bus ist ein Master-Slave-Bus: Das Bedienteil fragt einmal pro Sekunde beide Module ab und schreibt ihnen ihren Sollzustand. Die Module sprechen nur, wenn sie gefragt werden.

### Physikalische Schicht

- RS-485 halbduplex, 38400 Baud, 8 Datenbits + 9. Bit, 1 Stoppbit.
- 9. Bit = 1 bei Steuerbytes (Adresse, Befehl, Richtung, Rahmenende), 0 bei Datenbytes. Der ESP erzeugt es über das Paritätsbit: Für jedes Byte wird ODD oder EVEN so gewählt, dass das gewünschte 9. Bit herauskommt.
- Jedes einzelne Byte außer 0x80 wird vom Empfänger sofort mit 0x06 (ACK) quittiert. 0x1A bedeutet Abbruch.
- Zwischen Byte und ACK wird die Richtung umgeschaltet; das Senden eines Bytes darf deshalb nicht blockieren (der ESP wartet höchstens 10 ms auf das Sendeende und 20 ms auf das ACK).

### Rahmen

```
[Ziel] [0C] [02] [Register] [0F|0E] [Wert] [80]
9. Bit: 1    1    0     0         1      0     1
```

- Ziel: 0x84 = Ofen MS\_OS1, 0x88 = Verdampfer MS\_VD1.
- 0F = Schreiben, der Wert kommt vom Master. 0E = Lesen, der Wert kommt vom Modul; der Master quittiert ihn mit 06 und schließt mit 80.
- Daneben gibt es Leserahmen mit 0D statt 0C (Zählerstände, siehe Register 28–2B).

### Register

| Reg | Modul | Richtung | Bedeutung |
| --- | --- | --- | --- |
| 08 | 84, 88 | schreiben | Zustand: 02 Standby, 04 Bereit, 09 Betrieb, 0D bzw. 07 und 03 Ausschaltfolge |
| 09 | 84, 88 | schreiben | 05 in Bereit/Betrieb, 00 beim Ausschalten |
| 0A | 84 | schreiben | Licht: 02 an, 00 aus |
| 34 | 84 | schreiben | Bedienteil aktiv: 02 an, 00 aus |
| 39 / 49 | 84 / 88 | schreiben | Betriebsart-Kennung: 0A Bereit, 28 Ofen bereit im Dampfbad, 32 Betrieb, 3C Ausschalten, 00 aus |
| 30 | 84 | lesen | Kabinentemperatur in °C (erst ab Bereit/Betrieb aktuell) |
| 31 | 84 | schreiben | Solltemperatur in °C |
| 32 | 84 | schreiben | immer FF im Betrieb (Bedeutung unklar) |
| 33 | 84 | lesen | Ofen darf heizen: 02 ja (kein Relaiszustand!) |
| 33 | 88 | schreiben | Weitergabe von 84/33 an den Verdampfer |
| 42 | 88 | lesen | Verdampfer heizt: 02 ja |
| 42 | 84 | schreiben | Weitergabe von 88/42 an den Ofen (Ofen pausiert) |
| 40 | 88 | schreiben | Feuchtestufe × 10 |
| 41 | 88 | schreiben | Kurzzeitbetrieb: Restminuten (Start bei 15) |
| 14 | 88 | schreiben | Kabinentemperatur an den Verdampfer |
| 3F / 4F | 84 / 88 | lesen | Fehlercode, 0 = in Ordnung |
| 28/29, 2A/2B | 84 | lesen (0D) | vermutlich Betriebsstunden und Sitzungszähler (High-/Low-Byte) |

### Zyklus des Masters (1× pro Sekunde)

1. Licht-Block an 84: 08=02, 0A=Licht, 34=02.
2. Standby: nur der Licht-Block, keine Temperatur.
3. Bereit: 84: 08=04, 09=05, 39=0A, lies 3F. 88: 08=04, 09=05, 49=0A, lies 4F.
4. Sitzung Finnisch: 84: 08=09, 09=05, 39=32, lies 30, 32=FF, 31=Soll, 42=00, lies 33, lies 3F.
5. Sitzung Bio: wie Finnisch, zusätzlich 88: 08=09, 09=05, 49=32, lies 42, 40=Stufe, 41=Kurzzeit, 14=Temperatur, 33=Ofen darf heizen, lies 4F. In 84/42 geht der Heizzustand des Verdampfers zurück an den Ofen.
6. Sitzung Dampfbad: Ofen nur bereit (84: 08=04, 09=05, 39=28, lies 30 und 33), Verdampfer wie bei Bio.
7. Am Ende jedes Sitzungszyklus ein einzelnes Byte C1 ohne ACK (Bedeutung unbekannt, wird wie beim Bedienteil gesendet).
8. Ausschalten (einmalig): 84 und 88: 08=03, 09=00, 39/49=00; dann 84: 08=0D, 39=3C (nach Bio/Dampf auch 88: 08=07, 49=3C); dann 08=03, 39/49=00; zuletzt Licht-Block mit 34=00.
9. Aus: nichts mehr senden, genau wie ein ausgeschaltetes Bedienteil.

### Was wir dabei gelernt haben

- Lastmanagement: Ofen und Verdampfer heizen bei Bio nie gleichzeitig mit voller Last. Der Master reicht die beiden Heizsignale über Kreuz weiter (84/33 → 88/33, 88/42 → 84/42).
- Modul-Watchdog: Spricht etwa 6 s lang kein Master, schalten die Module das Heizrelais ab. Das ist eine eingebaute zweite Sicherheitsebene, falls der ESP abstürzt.
- 84/33 ist nur die Erlaubnis zu heizen. Ob der Ofen wirklich heizt, ergibt sich aus Erlaubnis und Ist < Soll.
- Im Standby liefert der Ofen eine veraltete Temperatur (z. B. 38 oder 22 °C). Die Anzeige ist deshalb außerhalb einer Sitzung leer und in den ersten 8 s einer Sitzung ebenfalls.
- Zum Ausschalten muss immer die vollständige Ausschaltfolge gesendet werden; einfach Schweigen lässt die Module zunächst im letzten Zustand.
- Zwei Master am Bus stören sich. Ist das alte Bedienteil eingeschaltet, muss der ESP im Mithörmodus sein (Master-Betrieb aus).
- Das Ofenmodul schaltet das Licht nur über den kompletten Licht-Block (08 = 02, 0A, 34 = 02). Ein einzelnes 0A im Zustand „Aus“ wird quittiert, aber nicht ausgeführt.
- Der Bus braucht einen definierten Ruhepegel (Bias). Ohne Bias antwortet das Ofenmodul mit 1A (Abbruch) statt 06.

## Firmware (ESPHome)

Die Firmware `sauna-mqtt.yaml` mit `sauna_bus.h` und `sauna_ui.js` ist ein ESPHome-Projekt (esp-idf). Der Schalter „Master-Betrieb“ entscheidet: an = der ESP steuert den Bus, aus = er hört nur mit und zeigt an, was das alte Bedienteil tut.

### Phasen

| Phase | Name | Was passiert |
| --- | --- | --- |
| 4 | Aus | nach dem Booten und nach jeder Sitzung; nichts wird gesendet |
| 0 | Standby | nur Licht-Block, Licht schaltbar. „Licht an“ im Zustand Aus wechselt automatisch hierher; „Licht aus“ führt dann über die Ausschaltfolge zurück nach Aus |
| 1 | Bereit | Module bereit, Fehlerregister werden gelesen |
| 2 | Sitzung | Finnisch, Bio oder Dampfbad nach dem Zyklus oben |
| 3 | Ausschalten | sendet einmal die Ausschaltfolge, dann Phase 4 |

### Sicherheit

- Am Panel an der Sauna (mit Schlüssel) startet „Sitzung starten“ direkt, ohne Freigabe – vorausgesetzt, die Tür ist zu und der Master-Betrieb an. Aus der Ferne (Weboberfläche ohne Schlüssel, Symcon) geht ein Start nur mit Fernstart-Freigabe.
- Fernstart nur nach Freigabe am Panel an der Sauna. Das Panel weist sich mit dem Schlüssel aus `panel_key` aus (Aufruf `http://<IP>/?panel=<Schlüssel>`, ohne spitze Klammern).
- Die Freigabe gilt unbegrenzt, bis die Tür geöffnet wird oder eine Sitzung startet (dann ist sie verbraucht).
- Bei offener Tür wird die Freigabe abgelehnt; der Toast am Panel nennt den Grund.
- Abschaltung einer Sitzung bei: abgelaufener Dauer, 4 h absolute Höchstdauer, 3 Lesefehlern der Temperatur in Folge, Übertemperatur (über 118 °C, im Dampfbad über 60 °C), Fehlercode in 3F oder 4F.
- Darunter liegt der Watchdog der Module (ca. 6 s ohne Master → Heizung aus).

### MQTT

Status als ein JSON-Objekt auf `sauna/state` (bei Änderungen, sonst jede Minute). Befehle als JSON auf `sauna/set`:

| Schlüssel | Beispiel | Wirkung |
| --- | --- | --- |
| licht | `{"licht":true}` | Licht an/aus |
| soll | `{"soll":90}` | Solltemperatur 40–110 °C |
| dauer | `{"dauer":60}` | Sitzungsdauer in Minuten, bis 4 h |
| modus | `{"modus":1}` | 0 Finnisch, 1 Bio, 2 Dampfbad |
| feuchte\_soll | `{"feuchte_soll":5}` | Feuchtestufe |
| kurzzeit\_soll | `{"kurzzeit_soll":true}` | 15 min Kurzzeitbetrieb des Verdampfers |
| master | `{"master":false}` | Master-Betrieb an/aus |
| aktion | `{"aktion":"beenden"}` | standby, bereit, beenden; starten nur mit gültiger Freigabe |
| freigabe | `{"freigabe":false}` | Freigabe aufheben (Erteilen nur mit Panel-Schlüssel) |
| fav\_apply / fav\_set | `{"fav_apply":0}` | Favorit anwenden bzw. speichern (liegen im ESP) |
| strom\_quelle, strom\_preis | `{"strom_preis":32}` | Preis in ct/kWh für die Kostenanzeige |
| ampel, prognose\_eur, prognose\_netz, prognose\_text | – | Kostenprognose aus Symcon |
| kommunikation | `{"kommunikation":false}` | Test des Modul-Watchdogs: Master schweigt |
| handy\_akku, handy\_laedt, handy\_temp | `{"handy_akku":57,"handy_temp":31.5}` | Akku des Wandpanels (kommt von Fully bzw. MacroDroid) |

Im Status kommen dazu `handy_akku`, `handy_laedt`, `handy_temp`, `handy_heiss` und `handy_laden`: Letzteres sagt, ob das Ladepad Strom haben soll. Unter `akku_min` (40 %) an, ab `akku_max` (70 %) aus, ab `akku_heiss` (40 °C) aus bis unter `akku_kuehl` (35 °C). Ohne Meldung seit 15 min steht es sicherheitshalber auf an.

Broker, Port, Benutzer, Passwort und Client-ID werden auf der ESPHome-Seite eingestellt (`http://<IP>/?esphome=1`) und nach „Neustart“ übernommen. Fehler 0x5 im Log bedeutet: Zugangsdaten falsch.

### Wichtige Einstellungen

- `logger: baud_rate: 0` – USB-Log aus; blockierende USB-Ausgabe hatte den Task-Watchdog ausgelöst.
- `CONFIG_LWIP_MAX_SOCKETS: 20` – genug Sockets für mehrere offene Weboberflächen (ESPHome 2026.11 verlangt mindestens 20).
- `secrets.yaml` (nicht im Repository): `wifi_ssid`, `wifi_password` und `panel_key`. Vorlage: `docs/firmware/secrets.example.yaml`.
- `substitutions`: `ofen_w` 9000, `verdampfer_w` 2000, MQTT-Präfix, `akku_min` 40, `akku_max` 70, `akku_heiss` 40, `akku_kuehl` 35.

## Bedienung

### Weboberfläche

- `http://<IP>/` zeigt die Sauna-Bedienung (gleiche Oberfläche wie die Symcon-Kachel): Ring für Soll- und Isttemperatur, Modus Finnisch/Bio/Dampfbad, Dauer, Favoriten (kurz tippen = anwenden, lang drücken = speichern), Licht, Starten/Beenden, Zahnrad für Technik.
- `http://<IP>/?esphome=1` zeigt die normale ESPHome-Seite mit allen Schaltern, Einstellungen und dem Log; oben führt „← Zur Sauna-Bedienung“ zurück.
- `http://<IP>/?panel=<Schlüssel>` macht den Browser zum Panel an der Sauna. Der Schlüssel wird im Browser gespeichert; nur dort erscheint „Fernstart aktivieren“.
- Außerhalb einer Sitzung wird der Bildschirm nach 120 s schwarz; während einer Sitzung bleibt er an.

### Wandpanel Xiaomi Mi 9

- Fully Kiosk Browser mit der Panel-Adresse als Startseite; Fully als Startbildschirm (HOME) gesetzt.
- MIUI: Autostart erlauben, „Pop-up-Fenster im Hintergrund anzeigen“ für Fully erlauben (ohne das startet Fully nach dem Booten nicht), Akku-Optimierung für Fully aus.
- Sperrbildschirm per adb ausgeschaltet: `adb shell locksettings set-disabled true`.
- Netzwerk im Ferienhaus über WireGuard (Omada als Server). Der öffentliche Schlüssel des Handys muss im Omada-Peer stehen; die Konfiguration kommt am einfachsten per QR-Code ins Handy.
- Bildschirmschoner: über Fully, gesteuert von der Weboberfläche (keiner während einer Sitzung).
- Akkustand melden, Weg 1: Fully PLUS mit aktivierter JavaScript-Schnittstelle (URL-Positivliste auf die ESP-IP). Die Weboberfläche schickt den Akkustand dann selbst. Die Browser-API allein geht nicht, sie läuft nur über HTTPS.
- Akkustand melden, Weg 2 (kostenlos): MacroDroid. Auslöser „Akkustand: beliebige Änderung“ und „Regelmäßiges Intervall: 5 min“; Aktion HTTP-Anfrage POST an `http://<ESP-IP>/text/UI%20Befehl/set?value=%7B%22handy_akku%22%3A[battery]%2C%22handy_temp%22%3A[battery_temp]%7D` (Platzhalter am besten über „…“ einfügen). MacroDroid braucht dieselben MIUI-Rechte wie Fully.
- Alternative ohne ESP und Symcon: MacroDroid schaltet den Shelly direkt (`/rpc/Switch.Set?id=0&on=false` bzw. `true`), mit Bedingung Akkustand ≥ 70 % bzw. ≤ 40 % und „Auto ON“-Timer im Shelly als Rückfallebene.
- Ausschalten ohne Ein/Aus-Taste: App, die das Ausschaltmenü über die Bedienungshilfe öffnet (z. B. „Shutdown (no Root)“). Manche Xiaomi starten beim Anlegen von Strom von selbst; vor dem Einbau mit dem Ladepad testen.

### Symcon

- Modul „Sauna“ aus dem Repository `TobiasBonhoeffer/SymconSauna` (Module Control). Die Instanz hängt an einem MQTT-Server bzw. -Client als Parent und bringt alle Variablen und die Kachel mit.
- Verbindung: Die Variable „Verbindung“ steht auf „getrennt“, wenn länger als die eingestellte Zeit (Standard 180 s) kein Status vom ESP kommt; dazu eine Warnung im Meldungsprotokoll. Daran ein Ereignis für eine Benachrichtigung hängen.
- Funktionen für Skripte: `SAUNA_Licht`, `SAUNA_Solltemperatur`, `SAUNA_Starten` (nur mit Freigabe), `SAUNA_Beenden`, `SAUNA_Strom`, `SAUNA_Prognose`.
- Wandpanel-Akku: Variablen „Wandpanel Akku“, „lädt“, „Akkutemperatur“, „zu warm“ und „soll laden“. Unter „Steckdose des Ladepads“ die Schaltvariable der Steckdose eintragen, dann schaltet das Modul sie selbst.
- Kostenprognose: Skript `docs/symcon/sauna_prognose.php` anlegen, oben die Variablen-IDs (PV-Leistung, PV-Prognose, Akkustand, Außentemperatur) und Preise eintragen, einmal ausführen. Es rechnet dann alle 10 min und schickt Ampel (0 grün … 100 rot), Euro-Betrag und Netzanteil an die Sauna.

## Installation, Update und Dateien

Alle Dateien liegen im Repository TobiasBonhoeffer/SymconSauna (privat) und zusätzlich im Paket `sauna_projekt.zip`.

| Pfad im Repository | Zweck |
| --- | --- |
| library.json, Sauna/ | Symcon-Modul „Sauna“ mit Kachel (Module Control lädt es direkt) |
| docs/firmware/sauna-mqtt.yaml | aktuelle Firmware (Master, MQTT, Weboberfläche, Wandpanel-Akku) |
| docs/firmware/sauna\_bus.h | Busfunktionen (9. Bit, ACK, Register lesen/schreiben) |
| docs/firmware/sauna\_ui.js | eigene Weboberfläche, wird von ESPHome mit ausgeliefert |
| docs/firmware/secrets.example.yaml | Vorlage für secrets.yaml (WLAN, Panel-Schlüssel) |
| docs/firmware/werkzeuge/ | frühere Firmwares zum Mitschneiden und Testen |
| docs/symcon/sauna\_prognose.php | Kostenprognose für die Ampel |
| docs/gehaeuse/sauna\_panel\_mi9\_frontpanel.stl | Frontpanel 133 × 171 × 4,5 mm mit Schienen, Vorderseite aufs Bett |
| docs/gehaeuse/sauna\_panel\_mi9\_ladebruecke\_druckfertig.stl | Ladebrücke mit 5,5 mm tiefer Mulde für das Ladepad |
| docs/gehaeuse/sauna\_panel\_mi9\_andruckleisten\_druckfertig.stl | zwei Andruckleisten oben und unten |
| docs/gehaeuse/sauna\_panel\_mi9.FCMacro | FreeCAD-Makro mit allen Maßen als Parametern |
| docs/platine/adapterplatine\_schaltplan.svg / .png | Schaltplan der Adapterplatine |

### Firmware flashen

1. Den Ordner `docs/firmware/` in den ESPHome-Ordner kopieren; `secrets.example.yaml` zu `secrets.yaml` umbenennen und WLAN-Daten und Panel-Schlüssel eintragen.
2. Erstes Mal per USB: `esphome run sauna-mqtt.yaml`.
3. Danach per WLAN: `esphome run sauna-mqtt.yaml --device <IP>` oder über `http://<IP>/?esphome=1` die fertige .bin hochladen.
4. Nach dem Flashen startet der ESP in „Aus“; Master-Betrieb ist standardmäßig an.

### Gehäuse

- Vier Teile: Frontpanel mit zwei 6,5 mm breiten Schienen hinten, Ladebrücke in der Mitte, Andruckleisten oben und unten. Alle aus PETG, ohne Stützen.
- Brücke und Leisten mit 8 Schrauben M2 × 10 auf die Schienen. Die Schrauben schneiden ihr Gewinde in die 1,7-mm-Vorbohrungen; vorne bleibt das Panel geschlossen.
- Auf die Mitte der Andruckleisten (16 mm) je ein 2 mm Filz- oder Schaumpad kleben; es drückt das Handy oben und unten in die Lippe.
- Über dem Kamerabuckel (bis 2 mm) haben Brücke und Leisten 3 mm Abstand (|x| > 10 mm im oberen 50-mm-Bereich).
- Ladepad (Ø 56 mm, 6,8 mm) in der Mulde der Brücke, Kabel durch den Kanal nach unten und hinten.
- Panel mit vier Schrauben durch die 3-mm-Löcher (12 mm vom Rand) an der Wand befestigen.

## Fehlersuche und offene Punkte

| Symptom | Ursache / Lösung |
| --- | --- |
| ESP startet neu, Log zeigt Task-Watchdog | USB-Logger blockiert → `baud_rate: 0`; zu viele offene Webseiten → LWIP-Sockets 16 |
| Weboberfläche bleibt auf „Verbinde“ | alte Firmware oder falsche IP; `?esphome=1` prüfen, Browser-Cache leeren |
| „Fernstart aktivieren“ fehlt | Panel-Schlüssel fehlt oder falsch (O statt 0, spitze Klammern mitgetippt) |
| Freigabe abgelehnt | Tür offen oder Reed-Kontakt unterbrochen; der Toast nennt den Grund |
| MQTT-Fehler 0x5 | Benutzer oder Passwort für den Broker falsch |
| Umlaute in Symcon als „Â·“ | doppelte UTF-8-Wandlung, im Modul behoben |
| Handy nicht erreichbar | WireGuard-Handshake prüfen: öffentlicher Schlüssel des Handys im Omada-Peer |
| Fully startet nach dem Booten nicht | MIUI-Rechte: Autostart und Pop-up im Hintergrund |
| „nicht alle Rahmen quittiert“, im Log `[bus] … Antwort 1A statt 06` oder Störbytes FE/FC/FF | kein Ruhepegel auf dem Bus: S1-2 und S1-3 einschalten |
| „nicht alle Rahmen quittiert“ mit S1-1 EIN | S1-1 ausschalten (siehe Adapterplatine) |
| Bedienteil zeigt Fehler, sobald die Platine dazwischen steckt | Kurzschluss auf der Platine (z. B. Weiß–Braun = 15 V auf B) oder RSE dauerhaft High; Bedienteil direkt am Ofen gegenprüfen, dann Platine durchmessen |
| ESP nicht erreichbar, Omada zeigt ihn aber als verbunden | Access Point „Kellergang“ hing (verbunden, aber kein Datenverkehr): AP neu starten, Firmware aktualisiert am 31.12.2026; Symcon-Variable „Verbindung“ meldet das künftig |
| ESP startet ständig neu, sobald das RS485-Modul steckt | Modul um einen Pin versetzt; Pinbelegung prüfen |
| Heizrelais fällt nach ca. 6 s ab | Master spricht nicht (Kommunikation angehalten, Absturz); das ist der gewollte Modul-Watchdog |

Offen bzw. noch zu testen:

- [ ] MQTT-Anmeldung an Symcon mit den richtigen Zugangsdaten
- [ ] Bio und Dampfbad je einmal beaufsichtigt komplett durchlaufen lassen
- [ ] Verhalten nach Watchdog-Test: setzen die Module sauber fort, wenn der Master wieder spricht?
- [ ] Kostenprognose in Symcon einrichten und mit echten Sitzungen eichen
- [ ] Fernstart-Freigabe mit dem richtigen Schlüssel am Wandpanel bestätigen
- [ ] Einbau vor Ort: Handy im Panel, Kamerabuckel frei, Ladepad lädt durch die Brücke
- [ ] Akkumeldung (Fully PLUS oder MacroDroid) einrichten, Steckdose in Symcon eintragen
- [ ] Testen, ob das Mi 9 beim Anlegen von Strom am Ladepad selbst startet
- [x] Adapterplatine gebaut und in Betrieb (31.12.2026: Senden und Mithören funktionieren)
- [ ] Firmware um den Schalter „Nur mithören“ (S1-4) erweitern
- [ ] S1-1 klären: Gegentest mit S1-1 EIN (schließt er den Bus kurz?)
- [ ] Beobachten, ob AP „Kellergang“ nach dem Firmware-Update stabil bleibt
- [ ] Unbekannt: Bedeutung von Byte C1, Register 32 = FF, Zähler 28–2B bestätigen
