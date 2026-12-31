# Sauna (WEKA / ESPHome)

Eigene Steuerung für eine WEKA-Sauna mit KLSA-Modulen (Ofen MS_OS1, Verdampfer MS_VD1):
ein XIAO ESP32-C3 ersetzt das Bedienteil am RS-485-Bus, mit Weboberfläche, MQTT und diesem Symcon-Modul.
Ausführliches Handbuch inkl. Busprotokoll: [docs/Handbuch.md](docs/Handbuch.md).
Alles außer dem Symcon-Modul liegt unter `docs/`, weil Symcon im Hauptordner nur Modulordner (und wenige Ausnahmen wie `docs/`) akzeptiert.

| Ordner | Inhalt |
| --- | --- |
| `Sauna/` | Symcon-Modul „Sauna“ (wird von der Module Control geladen) |
| `docs/firmware/` | ESPHome-Firmware (`sauna-mqtt.yaml`, `sauna_bus.h`, `sauna_ui.js`), Vorlage `secrets.example.yaml`, frühere Test-Firmwares |
| `docs/symcon/` | Skript für die Kostenprognose |
| `docs/gehaeuse/` | 3D-Druck: Frontpanel, Ladebrücke, Andruckleisten (STL) und FreeCAD-Makro |
| `docs/platine/` | Schaltplan der Adapterplatine |
| `docs/` | Handbuch |

## Symcon-Modul

Ein Symcon-Gerät "Sauna" für die ESPHome-Saunasteuerung. Es hängt unter einer
MQTT-Server- oder MQTT-Client-Instanz und enthält alle Sauna-Variablen.

- Lesen: <Präfix>/state (JSON) -> Variablen
- Schreiben: Solltemperatur, Dauer, Licht, Master-Betrieb, Aktion -> <Präfix>/set (JSON)

Installation: Ordner "SymconSauna" in das Modul-Verzeichnis von Symcon kopieren
(oder als Git-Repository über die Module Control einbinden), Symcon neu laden,
dann Instanz "Sauna" unter der MQTT-Instanz hinzufügen.

## Wandpanel-Akku

Das Wandpanel meldet seinen Akkustand an den ESP (Variablen „Wandpanel Akku“, „Wandpanel lädt“).
Der ESP berechnet daraus „Wandpanel soll laden“: unter 40 % an, ab 70 % aus (Schaltpunkte in der
ESP-Konfiguration: `akku_min`, `akku_max`). Kommt 15 Minuten lang keine Meldung, steht der Wert auf „an“.
Optional meldet das Panel auch die Akkutemperatur („Wandpanel Akkutemperatur“); ab 40 °C wird nicht geladen, erst unter 35 °C wieder
(`akku_heiss`, `akku_kuehl`).
Ist in der Instanz eine Steckdose für das Ladepad eingetragen, schaltet das Modul sie automatisch.

## Strompreise

In der Instanz drei Preise in ct/kWh eintragen (Solar, Batterie, Netz). Das Modul schickt alle 10 Minuten
den passenden Preis an die Sauna. Welche Quelle gilt, bestimmt die Variable „Strom-Quelle“:
fest Solar/Batterie/Netz oder „Automatisch“. Automatisch heißt: „Solar“ ab der eingestellten PV-Leistung,
sonst „Batterie“ ab dem eingestellten Akkustand, sonst „Netz“ (PV- und Akku-Variable optional).

## Verbindungsüberwachung

Die Variable „Verbindung“ zeigt, ob der ESP erreichbar ist. Er schickt seinen Status mindestens einmal pro
Minute; kommt länger als die eingestellte Zeit (Standard 180 s) nichts, springt sie auf „getrennt“ und es
erscheint eine Warnung im Meldungsprotokoll. Mit dem nächsten Status steht sie wieder auf „verbunden“.
An die Variable lässt sich ein Ereignis für eine Benachrichtigung hängen.
