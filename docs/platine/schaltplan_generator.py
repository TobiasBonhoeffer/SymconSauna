#!/usr/bin/env python3
# Schaltplan Adapterplatine Sauna-Bus -> SVG
W, H = 1960, 960
o = []
def add(s): o.append(s)
def line(x1, y1, x2, y2, w=2): add(f'<line x1="{x1}" y1="{y1}" x2="{x2}" y2="{y2}" stroke="#111" stroke-width="{w}"/>')
def poly(pts): add('<polyline fill="none" stroke="#111" stroke-width="2" points="' + " ".join(f"{x},{y}" for x, y in pts) + '"/>')
def dot(x, y): add(f'<circle cx="{x}" cy="{y}" r="4.5" fill="#111"/>')
def text(x, y, t, size=14, anchor="start", weight="normal", color="#111", style=""):
    add(f'<text x="{x}" y="{y}" font-size="{size}" text-anchor="{anchor}" font-weight="{weight}" fill="{color}" {style}>{t}</text>')
def box(x, y, w, h, fill="#fff"): add(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="6" fill="{fill}" stroke="#111" stroke-width="2"/>')
def gnd(x, y):
    line(x, y, x, y + 10)
    line(x - 12, y + 10, x + 12, y + 10); line(x - 8, y + 15, x + 8, y + 15); line(x - 4, y + 20, x + 4, y + 20)
def netlab(x, y, t, up=True, color="#b4451f"):
    # Netzname mit kleinem Fähnchen
    yy = y - 6 if up else y + 18
    text(x, yy, t, 14, "middle", "bold", color)
def res_v(x, y1, y2, lab, lab2=""):
    m = (y1 + y2) / 2
    line(x, y1, x, m - 18); line(x, m + 18, x, y2)
    add(f'<rect x="{x-8}" y="{m-18}" width="16" height="36" fill="#fff" stroke="#111" stroke-width="2"/>')
    text(x + 14, m - 2, lab, 13, weight="bold"); text(x + 14, m + 14, lab2, 12)
def res_h(x1, x2, y, lab, lab2=""):
    m = (x1 + x2) / 2
    line(x1, y, m - 18, y); line(m + 18, y, x2, y)
    add(f'<rect x="{m-18}" y="{y-8}" width="36" height="16" fill="#fff" stroke="#111" stroke-width="2"/>')
    text(m, y - 14, lab, 13, "middle", "bold"); text(m, y + 26, lab2, 12, "middle")
def cap_v(x, y1, y2, lab, lab2="", left=False):
    m = (y1 + y2) / 2
    line(x, y1, x, m - 4); line(x, m + 4, x, y2)
    line(x - 12, m - 4, x + 12, m - 4, 3); line(x - 12, m + 4, x + 12, m + 4, 3)
    if left:
        text(x - 16, m - 2, lab, 13, "end", "bold"); text(x - 16, m + 14, lab2, 12, "end")
    else:
        text(x + 16, m - 2, lab, 13, weight="bold"); text(x + 16, m + 14, lab2, 12)
def sw_v(x, y1, y2, lab):
    # Schalter (DIP) senkrecht
    m = (y1 + y2) / 2
    line(x, y1, x, m - 12); line(x, m + 12, x, y2)
    add(f'<circle cx="{x}" cy="{m-12}" r="3" fill="#fff" stroke="#111" stroke-width="2"/>')
    add(f'<circle cx="{x}" cy="{m+12}" r="3" fill="#fff" stroke="#111" stroke-width="2"/>')
    line(x, m + 12, x - 13, m - 10)
    text(x - 18, m + 5, lab, 13, "end", "bold", "#1f5fb4")
def diode_h(x1, x2, y, lab, lab2=""):
    m = (x1 + x2) / 2
    line(x1, y, m - 10, y); line(m + 10, y, x2, y)
    add(f'<polygon points="{m-10},{y-10} {m-10},{y+10} {m+8},{y}" fill="#111"/>')
    line(m + 9, y - 11, m + 9, y + 11, 3)
    text(m, y - 18, lab, 13, "middle", "bold"); text(m, y + 30, lab2, 12, "middle")

add(f'<rect width="{W}" height="{H}" fill="#fff"/>')
text(30, 36, "Adapterplatine Sauna-Bus – XIAO ESP32-C3 + Waveshare RS485 Board (3,3 V) + Step-down-Modul", 22, weight="bold")

# ---------- Busbuchsen ----------
COL = {"+15 V": "#888", "A": "#2e8b3a", "B": "#7a4a1e", "GND": "#c9a400"}
rails = {"+15 V": 210, "A": 240, "B": 270, "GND": 300}
names = [("Weiß", "+15 V"), ("Grün", "A"), ("Braun", "B"), ("Gelb", "GND")]
for (jx, jy, title) in [(30, 110, "J1  RJ-22 · zum Ofen"), (30, 300, "J2  RJ-22 · Bedienteil")]:
    box(jx, jy, 130, 150)
    text(jx, jy - 10, title, 13, weight="bold")
    for i, (farbe, net) in enumerate(names):
        y = jy + 30 + 30 * i
        add(f'<circle cx="{jx+16}" cy="{y-5}" r="6" fill="{COL[net]}" stroke="#111" stroke-width="1"/>')
        text(jx + 28, y, f"{farbe}  {net}", 13)
        line(jx + 130, y - 5, rails[net], y - 5)
        dot(rails[net], y - 5)
# Schienen
line(210, 70, 210, 415)          # +15 V
line(240, 165, 240, 430)         # A
line(270, 195, 270, 530)         # B
line(300, 225, 300, 690)         # GND
gnd(300, 690)
text(30, 500, "Beide Buchsen gleich herum bestücken,", 12, color="#555")
text(30, 516, "Kontakt für Kontakt parallel.", 12, color="#555")
text(30, 532, "Adernfarben vor dem ersten Einstecken", 12, color="#555")
text(30, 548, "mit dem Multimeter prüfen (Weiß–Gelb ≈ 15 V).", 12, color="#555")

# ---------- Versorgung ----------
line(210, 70, 330, 70)
res_h(330, 420, 70, "F1", "PTC 200 mA")
diode_h(420, 520, 70, "D1", "SS14")
line(520, 70, 620, 70)
box(620, 40, 170, 90, "#fff7ec")
text(705, 98, "U1  Step-down-Modul", 13, "middle", "bold")
text(705, 114, "(Amazon B0B92ZDK6T)", 12, "middle")
text(628, 75, "IN+", 11); text(782, 75, "OUT+", 11, "end")
text(632, 126, "", 11); text(778, 126, "", 11, "end"); text(628, 58, "", 11)
line(645, 130, 645, 150); gnd(645, 150); line(765, 130, 765, 150); gnd(765, 150)
text(652, 146, "IN−", 11); text(758, 146, "OUT−", 11, "end")
text(705, 182, "vor dem ersten Anschließen auf 5,0 V einstellen", 11, "middle", "bold", "#b4451f")
line(790, 70, 900, 70)
diode_h(900, 980, 70, "D2", "SS14")
line(980, 70, 1160, 70); line(1160, 70, 1160, 160)
netlab(1060, 70, "+5 V")

# ---------- RS-485-Transceiver ----------
box(640, 390, 180, 180, "#eef4ff")
text(730, 470, "U2", 15, "middle", "bold")
text(730, 488, "Waveshare RS485", 12, "middle")
text(730, 504, "Board 3,3 V (SP3485)", 12, "middle")
pinsL = [("A (rechts)", 430), ("B (links)", 530)]
for t, y in pinsL: text(648, y + 4, t, 12)
pinsR = [("RO", 415), ("RSE", 467), ("DI", 545)]
for t, y in pinsR: text(812, y + 4, t, 12, "end")
text(730, 406, "VCC", 11, "middle"); text(730, 564, "GND", 11, "middle")
line(730, 390, 730, 345); netlab(730, 345, "3V3")
line(730, 570, 730, 600); gnd(730, 600)

# A- und B-Leitung
line(240, 430, 640, 430); line(270, 530, 640, 530)
# TVS
dot(350, 430); dot(390, 530)
poly([(350, 430), (350, 610)]); poly([(390, 530), (390, 610)])
box(330, 610, 80, 40, "#fff")
text(370, 628, "D3 SM712", 12, "middle", "bold"); text(370, 644, "TVS (optional)", 10, "middle")
line(370, 650, 370, 670); gnd(370, 670)
# S1-1 Abschluss
dot(460, 430); dot(460, 530)
sw_v(460, 430, 470, "S1-1")
res_v(460, 470, 530, "R1", "120 Ω")
add('<rect x="392" y="438" width="130" height="84" rx="6" fill="none" stroke="#1f5fb4" stroke-width="1.5" stroke-dasharray="5,4"/>')
text(430, 700, "R1 sitzt auf dem Modul und ist fest aktiv.", 11, color="#b4451f")
text(430, 715, "S1-1 immer AUS: mit EIN ≈ 1 Ω zwischen A und B", 11, color="#b4451f")
text(430, 730, "gemessen (noch nicht endgültig geklärt).", 11, color="#b4451f")
# S1-2 Bias A nach 3V3
dot(540, 430)
res_v(540, 330, 390, "R2", "680 Ω")
sw_v(540, 390, 430, "S1-2")
netlab(540, 330, "3V3")
# S1-3 Bias B nach GND
dot(600, 530)
sw_v(600, 530, 575, "S1-3")
res_v(600, 575, 640, "R3", "680 Ω")
gnd(600, 640)

# ---------- XIAO ----------
box(1100, 160, 220, 500, "#f3f3f3")
text(1210, 200, "XIAO ESP32-C3", 16, "middle", "bold")
text(1210, 218, "USB-C bleibt nutzbar", 11, "middle", color="#555")
text(1160, 178, "5V", 11, "middle");
text(1260, 178, "3V3", 11, "middle")
line(1260, 160, 1260, 120); netlab(1260, 120, "3V3")
xpins = [("D10 / GPIO10", 260), ("D7 / GPIO20  RX", 415), ("D2 / GPIO4  DE", 467), ("D3 / GPIO5  TX", 545), ("D1 / GPIO3", 610)]
for t, y in xpins:
    text(1108, y + 4, t, 12)
text(1210, 654, "GND", 11, "middle"); line(1210, 660, 1210, 690); gnd(1210, 690)

# RO -> RX
line(820, 415, 1100, 415)
# /RE + DE gebrückt -> D2, R4 nach GND
line(820, 467, 860, 467)
line(860, 467, 1100, 467)
dot(920, 467)
line(920, 467, 920, 570); res_v(920, 570, 650, "R4", "2,2 kΩ")
gnd(920, 650)
text(934, 640, "Low = Empfangen", 11, color="#555")
# DI <- TX
line(820, 545, 1100, 545)

# D10 Nur-mithören
dot(1000, 260); line(1000, 260, 1100, 260)
sw_v(1000, 260, 320, "S1-4")
gnd(1000, 320)
text(990, 245, "geschlossen = nur mithören", 11, "end", color="#1f5fb4")
text(990, 230, "(interner Pull-up)", 11, "end", color="#555")

# Türkontakt
box(560, 760, 110, 70)
text(615, 752, "J3  Reed Tür", 13, "middle", "bold")
text(570, 785, "1", 12); text(570, 815, "2", 12)
line(670, 780, 760, 780)
res_h(760, 860, 780, "R6", "1 kΩ")
line(860, 780, 1070, 780); dot(960, 780); dot(1010, 780)
line(1070, 780, 1070, 610); line(1070, 610, 1100, 610)
cap_v(960, 780, 860, "C4", "100 nF"); gnd(960, 860)
res_v(1010, 700, 780, "R5", "10 kΩ"); netlab(1010, 700, "3V3")
line(670, 810, 730, 810); line(730, 810, 730, 830); gnd(730, 830)
text(560, 852, "Tür zu = Kontakt zu = Low", 11, color="#555")

# ---------- Tabelle S1 ----------
tx, ty = 30, 720
text(tx, ty, "S1 (4-fach DIP)", 14, weight="bold")
rows = [("", "ESP ist Master", "Altes Bedienteil dran"),
        ("S1-1  (Abschluss)", "AUS", "AUS"),
        ("S1-2 + S1-3  Ruhepegel", "EIN", "EIN (stört nicht)"),
        ("S1-4  nur mithören", "egal (noch ohne Funktion)", "egal")]
for i, r in enumerate(rows):
    y = ty + 24 + 22 * i
    w = "bold" if i == 0 else "normal"
    text(tx, y, r[0], 12, weight="bold")
    text(tx + 230, y, r[1], 12, "middle", w)
    text(tx + 370, y, r[2], 12, "middle", w)

text(30, 912, "Waveshare-Modul: 120 Ω fest aktiv, keine Bias-Widerstände – darum S1-2/S1-3 im Master-Betrieb EIN, S1-1 immer AUS (Stand 31.12.2026).", 12, color="#b4451f")
text(30, 930, "Bus an die Schraubklemme des Moduls (links B, rechts A), nicht an die RJ11-Buchse. R4 hält RSE beim Booten auf Low = Empfang.", 12, color="#b4451f")
text(30, 948, "Kondensatoren an Ein- und Ausgang sind auf beiden Modulen schon vorhanden.", 12, color="#555")

# ---------- XIAO-Pinbelegung (Ansicht von oben, USB-C oben) ----------
add('<line x1="1400" y1="80" x2="1400" y2="900" stroke="#ccc" stroke-width="1.5" stroke-dasharray="6,5"/>')
text(1670, 110, "XIAO ESP32-C3 – Anschlüsse", 17, "middle", "bold")
text(1670, 130, "Ansicht von oben (Bauteilseite), USB-C oben", 12, "middle", color="#555")
bx, by, bw, bh = 1615, 165, 110, 300
add(f'<rect x="{bx}" y="{by}" width="{bw}" height="{bh}" rx="8" fill="#e8e8e8" stroke="#111" stroke-width="2"/>')
add(f'<rect x="{bx+bw/2-22}" y="{by-14}" width="44" height="26" rx="6" fill="#bbb" stroke="#111" stroke-width="2"/>')
text(bx + bw/2, by + 4, "USB-C", 10, "middle", "bold")
links = [("D0", "GPIO2", None), ("D1", "GPIO3", "Türkontakt J3 (R6, R5)"), ("D2", "GPIO4", "RSE + R4 2,2 kΩ → GND"),
         ("D3", "GPIO5", "DI Waveshare (TX)"), ("D4", "GPIO6", None), ("D5", "GPIO7", None), ("D6", "GPIO21", None)]
rechts = [("5V", "", "5 V von D2 (Step-down)"), ("GND", "", "GND (Bus gelb, Module)"), ("3V3", "", "VCC Waveshare, R2, R5"),
          ("D10", "GPIO10", "S1-4 (nur mithören)"), ("D9", "GPIO9", None), ("D8", "GPIO8", None), ("D7", "GPIO20", "RO Waveshare (RX)")]
pitch = 40
for i, (pin, gpio, ziel) in enumerate(links):
    y = by + 30 + i * pitch
    farbe = "#b4451f" if ziel else "#999"
    add(f'<circle cx="{bx+12}" cy="{y}" r="7" fill="{"#f6c9a8" if ziel else "#fff"}" stroke="#111" stroke-width="1.5"/>')
    text(bx + 24, y + 4, pin, 11, weight="bold")
    if ziel:
        line(bx + 5, y, bx - 20, y)
        text(bx - 26, y - 2, ziel, 12, "end", "bold", farbe)
        text(bx - 26, y + 13, f"{pin} / {gpio}", 11, "end", color="#555")
    else:
        text(bx - 14, y + 4, f"{pin} / {gpio} – frei", 11, "end", color="#999")
for i, (pin, gpio, ziel) in enumerate(rechts):
    y = by + 30 + i * pitch
    farbe = "#b4451f" if ziel else "#999"
    add(f'<circle cx="{bx+bw-12}" cy="{y}" r="7" fill="{"#f6c9a8" if ziel else "#fff"}" stroke="#111" stroke-width="1.5"/>')
    text(bx + bw - 24, y + 4, pin, 11, "end", "bold")
    lab = pin + (f" / {gpio}" if gpio else "")
    if ziel:
        line(bx + bw - 5, y, bx + bw + 20, y)
        text(bx + bw + 26, y - 2, ziel, 12, "start", "bold", farbe)
        text(bx + bw + 26, y + 13, lab, 11, "start", color="#555")
    else:
        text(bx + bw + 14, y + 4, lab + (" – frei (BOOT-Taste)" if pin == "D9" else " – frei"), 11, "start", color="#999")
text(1670, by + bh + 40, "Belegte Pins orange. D6/D7 sind die Standard-UART-Pins;", 12, "middle", color="#555")
text(1670, by + bh + 58, "die Firmware sendet auf D3 (GPIO5) und empfängt auf D7 (GPIO20).", 12, "middle", color="#555")
text(1670, by + bh + 76, "Die Pin-Namen stehen auf der Unterseite des XIAO.", 12, "middle", color="#555")

svg = f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{H}" viewBox="0 0 {W} {H}" font-family="Helvetica, Arial, sans-serif">' + "".join(o) + "</svg>"
open("/home/claude/platine/adapterplatine_schaltplan.svg", "w").write(svg)
print("ok")
