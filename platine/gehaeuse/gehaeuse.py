# Gehäuse für die Adapterplatine (Lochraster 90 x 70 mm)
import trimesh, numpy as np
from shapely.geometry import box, Point
OUT='/home/claude/gehaeuse/'
# --- Platine (Ursprung: vordere linke Ecke, Vorderkante = Seite mit den Steckern) ---
PCB_B, PCB_T, PCB_D = 70.0, 90.0, 1.5      # Stecker an der kurzen Seite (70 mm) = Vorderkante
LOCH_RAND = 2.25
# --- Stecker (an der Vorderkante, bündig auf der Platine, ragen 2 mm über die Kante) ---
RJ_X0, RJ_B, RJ_H = 9.5, 23.5, 11.5          # Abstand von links, Breite, Höhe über Platine
REED_RECHTS, REED_B, REED_H = 27.5, 6.0, 5.0  # Abstand rechte Steckerkante <-> rechte Platinenkante
LUFT = 0.3                                    # Spiel je Seite in den Ausschnitten
# --- Gehäuse ---
WAND, BODEN, DECKE = 2.0, 2.0, 2.0        # 2 mm Wand = 2 mm Überstand der Stecker -> bündig
HOEHE = 30.0
SPALT_VORN, SPALT_HINTEN = 0.0, 1.0           # Platine liegt vorne direkt an der Wand
SEITE = 7.5                                   # Platz links/rechts für die Schraubdome
STEHER_H, STEHER_D, PILOT_PCB = 5.0, 5.0, 1.6 # Platinenhalter für Schrauben 2 x 7
DOM_D, PILOT_DECKEL, DURCH, KOPF_D, KOPF_UNTEN = 6.5, 2.1, 2.9, 5.6, 2.0  # Schrauben 2,5 x 11
WANDLOCH_D = 4.5                              # zwei Löcher im Boden zum Anschrauben
WANDLOECHER = False                           # Gehäuse wird nicht an die Wand geschraubt
LIPPE_T, LIPPE_H = 1.2, 2.0                   # Führungslippe des Deckels (Seitenwände)

z_pcb_u = BODEN + STEHER_H
z_teil = z_pcb_u + PCB_D                      # Trennebene = Platinenoberseite
ix0, ix1 = -SEITE, PCB_B + SEITE
iy0, iy1 = -SPALT_VORN, PCB_T + SPALT_HINTEN
ox0, ox1, oy0, oy1 = ix0 - WAND, ix1 + WAND, iy0 - WAND, iy1 + WAND
dome = [(sx, sy) for sx in (ix0 + DOM_D/2, ix1 - DOM_D/2) for sy in (iy0 + DOM_D/2 + 1, iy1 - DOM_D/2 - 1)]
steher = [(x, y) for x in (LOCH_RAND, PCB_B - LOCH_RAND) for y in (LOCH_RAND, PCB_T - LOCH_RAND)]
reed_x0 = PCB_B - REED_RECHTS - REED_B

def rrect(x0, y0, x1, y1, r):
    return box(x0 + r, y0 + r, x1 - r, y1 - r).buffer(r, quad_segs=16)
def ex(p, z0, z1):
    m = trimesh.creation.extrude_polygon(p, z1 - z0); m.apply_translation([0, 0, z0]); return m
def cyl(d, z0, z1, x, y):
    c = trimesh.creation.cylinder(radius=d/2, height=z1 - z0, sections=40); c.apply_translation([x, y, (z0 + z1)/2]); return c
def quader(x0, y0, x1, y1, z0, z1): return ex(box(x0, y0, x1, y1), z0, z1)
U = lambda ms: trimesh.boolean.union(ms, engine='manifold')
D = lambda a, b: trimesh.boolean.difference([a, b], engine='manifold')
aussen = rrect(ox0, oy0, ox1, oy1, 3.0)
innen = rrect(ix0, iy0, ix1, iy1, 1.0)
schlitze = lambda z0: [quader(RJ_X0 - LUFT, oy0 - 1, RJ_X0 + RJ_B + LUFT, iy0 + 0.5, z0, z_teil + RJ_H + 0.4),
                       quader(reed_x0 - LUFT, oy0 - 1, reed_x0 + REED_B + LUFT, iy0 + 0.5, z0, z_teil + REED_H + 0.4)]

# ---------- Unterteil ----------
teile = [ex(aussen.difference(innen), 0, z_teil), ex(aussen, 0, BODEN)]
teile += [cyl(STEHER_D, BODEN - 0.1, z_pcb_u, x, y) for x, y in steher]
teile += [cyl(DOM_D, BODEN - 0.1, z_teil, x, y) for x, y in dome]
unterteil = U(teile)
cut = [cyl(PILOT_PCB, z_pcb_u - 5.5, z_pcb_u + 1, x, y) for x, y in steher]
for x, y in dome:
    cut += [cyl(KOPF_D, -1, z_teil - KOPF_UNTEN, x, y), cyl(DURCH, -1, z_teil + 1, x, y)]
for x in ((PCB_B * 0.3, PCB_B * 0.7) if WANDLOECHER else ()):
    cut += [cyl(WANDLOCH_D, -1, BODEN + 1, x, PCB_T / 2)]
    r = WANDLOCH_D / 2 + 2.2                    # Senkung 90° für Senkkopfschrauben, Kopf liegt innen auf dem Boden
    k = trimesh.creation.cone(radius=r, height=r, sections=40)
    k.apply_transform(trimesh.transformations.rotation_matrix(np.pi, [1, 0, 0]))   # breite Seite nach oben
    k.apply_translation([x, PCB_T / 2, BODEN + 0.01])
    cut += [k]
unterteil = D(unterteil, U(cut))

# ---------- Deckel (Einbaulage) ----------
teile = [ex(aussen.difference(innen), z_teil, HOEHE), ex(aussen, HOEHE - DECKE, HOEHE)]
teile += [cyl(DOM_D, z_teil, HOEHE - DECKE + 0.1, x, y) for x, y in dome]
ly0, ly1 = iy0 + DOM_D + 2, iy1 - DOM_D - 2
teile += [quader(ix0, ly0, ix0 + LIPPE_T, ly1, z_teil - LIPPE_H, z_teil + 0.1),
          quader(ix1 - LIPPE_T, ly0, ix1, ly1, z_teil - LIPPE_H, z_teil + 0.1)]
deckel = U(teile)
cut = schlitze(z_teil - 0.01) + [cyl(PILOT_DECKEL, z_teil - 1, z_teil + 10, x, y) for x, y in dome]
deckel = D(deckel, U(cut))

# ---------- Gravur auf dem Deckel ----------
GRAVUR = [("Sauna", 9.0, 14.0), ("Controller", 7.0, 1.0), ("ESP32-C3", 4.5, -11.0)]   # Text, Schrifthöhe (mm), Lage über Deckelmitte (mm)
GRAVUR_TIEFE = 0.6
def text_poly(txt, hoehe):
    from matplotlib.textpath import TextPath
    from matplotlib.font_manager import FontProperties
    from shapely.geometry import Polygon
    from shapely.ops import unary_union
    pfad = TextPath((0, 0), txt, size=10, prop=FontProperties(family='DejaVu Sans', weight='bold'))
    ergebnis = Polygon()
    for ring in pfad.to_polygons():
        if len(ring) >= 3:
            ergebnis = ergebnis.symmetric_difference(Polygon(ring).buffer(0))   # Innenräume (o, e, a ...) bleiben stehen
    x0, y0, x1, y1 = ergebnis.bounds
    from shapely import affinity
    k = hoehe / (y1 - y0)                     # Höhe der Großbuchstaben = Schrifthöhe
    ergebnis = affinity.scale(ergebnis, k, k, origin=(0, 0))
    x0, y0, x1, y1 = ergebnis.bounds
    return affinity.translate(ergebnis, -(x0 + x1) / 2, -(y0 + y1) / 2)
mx, my = (ix0 + ix1) / 2, (iy0 + iy1) / 2
gravur = []
for txt, h, dy in GRAVUR:
    from shapely import affinity
    p = affinity.translate(text_poly(txt, h), mx, my + dy)
    for g in getattr(p, 'geoms', [p]):
        gravur.append(ex(g, HOEHE - GRAVUR_TIEFE, HOEHE + 1))
    print('Gravur', txt, 'Breite', round(p.bounds[2] - p.bounds[0], 1), 'mm')
deckel = D(deckel, U(gravur))

# ---------- Probedruck: vordere Leiste mit den zwei vorderen Platinenhaltern ----------
TIEFE = 12.0
p_aussen = rrect(ox0, oy0, ox1, iy0 + TIEFE, 3.0).intersection(box(ox0, oy0, ox1, iy0 + TIEFE))
p_innen = box(ix0, iy0, ix1, iy0 + TIEFE + 1)
z_oben = z_teil + RJ_H + 0.4                  # Wand endet genau an der Oberkante der RJ-Aussparung
teile = [ex(p_aussen, 0, 1.2), ex(p_aussen.difference(p_innen), 0, z_oben)]
teile += [cyl(STEHER_D, 1.1, z_pcb_u, x, y) for x, y in steher if y < 10]
probe = U(teile)
cut = schlitze(z_teil - 0.01) + [cyl(PILOT_PCB, z_pcb_u - 5.5, z_pcb_u + 1, x, y) for x, y in steher if y < 10]
# Reed-Aussparung im Probedruck nach oben offen, damit die Platine von oben eingelegt werden kann
cut += [quader(reed_x0 - LUFT, oy0 - 1, reed_x0 + REED_B + LUFT, iy0 + 0.5, z_teil + REED_H + 0.3, z_oben + 1)]
probe = D(probe, U(cut))

# ---------- Export (druckfertig) ----------
def aufs_bett(m, umdrehen=False):
    m = m.copy()
    if umdrehen: m.apply_transform(trimesh.transformations.rotation_matrix(np.pi, [1, 0, 0]))
    m.apply_translation(-np.array([m.bounds[0][0], m.bounds[0][1], m.bounds[0][2]])); return m
aufs_bett(unterteil).export(OUT + 'adapter_gehaeuse_unterteil.stl')
aufs_bett(deckel, True).export(OUT + 'adapter_gehaeuse_deckel.stl')
aufs_bett(probe).export(OUT + 'adapter_gehaeuse_probedruck.stl')
for n, m in (('Unterteil', unterteil), ('Deckel', deckel), ('Probe', probe)):
    print(n, 'dicht' if m.is_watertight else 'UNDICHT', [round(v, 1) for v in m.extents])
print('Außen', round(ox1 - ox0, 1), 'x', round(oy1 - oy0, 1), 'x', HOEHE, '| Trennebene z =', z_teil, '| Platine z', z_pcb_u, '..', z_teil)
print('RJ x', RJ_X0, '..', RJ_X0 + RJ_B, '| Reed x', reed_x0, '..', reed_x0 + REED_B, '| Stecker-Vorderseite', round(-2.0 - oy0, 2), 'mm hinter der Außenwand')
print('Deckelschraube: Kopf auf z', z_teil - KOPF_UNTEN, '-> im Deckel', round(11 - KOPF_UNTEN, 1), 'mm | Platinenschraube im Steher', 7 - PCB_D, 'mm')
# Kollision: Platine + Stecker gegen Gehäuse
pcb = quader(0, 0, PCB_B, PCB_T, z_pcb_u, z_teil)
rj = quader(RJ_X0, -2, RJ_X0 + RJ_B, 14, z_teil, z_teil + RJ_H)
rd = quader(reed_x0, -2, reed_x0 + REED_B, 8, z_teil, z_teil + REED_H)
for n, m in (('Unterteil', unterteil), ('Deckel', deckel)):
    v = sum(trimesh.boolean.intersection([k, m], engine='manifold').volume for k in (pcb, rj, rd))
    print('Kollision', n, round(v, 3))
sc = trimesh.Scene()
unterteil.visual.face_colors = [200, 200, 200, 255]; deckel.visual.face_colors = [240, 140, 50, 160]
for m, c in ((pcb, [40, 150, 60, 255]), (rj, [30, 30, 30, 255]), (rd, [250, 250, 250, 255])): m.visual.face_colors = c; sc.add_geometry(m)
sc.add_geometry(unterteil); d2 = deckel.copy(); d2.apply_translation([0, 0, 25]); sc.add_geometry(d2)
sc.export(OUT + 'vorschau.glb')
