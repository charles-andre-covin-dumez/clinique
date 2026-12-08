import random
random.seed(42)
services = {4: ('Chirurgie', 6, 6, 0.88), 2: ('Neurologie', 3, 6, 0.75), 3: ('Radiologie', 1, 4, 0.40)}
prefix = {4: '1', 2: '2', 3: '3'}
chambres = []
cid = 1
for s, (lib, doubles, simples, _) in services.items():
    n = 1
    for i in range(doubles):
        chambres.append((cid, f"{prefix[s]}{n:02d}", 2, 'DISPONIBLE', s)); cid += 1; n += 1
    for i in range(simples):
        chambres.append((cid, f"{prefix[s]}{n:02d}", 1, 'DISPONIBLE', s)); cid += 1; n += 1
chambres.append((cid, '210', 1, 'MAINTENANCE', 2)); cid += 1

noms = ["ADAM","BERNARD","BOUCHER","CARPENTIER","DELMOTTE","DUMONT","FOURNIER","GAUTHIER","HENNEBERT","LECLERCQ",
        "LEGRAND","LEMAIRE","MASSON","MERCIER","MOREL","NOEL","PERRIN","POULAIN","RICHARD","ROUSSEAU",
        "SCHMITT","THOMAS","VASSEUR","VERDIER","WALLET","DEVOS","DUHAMEL","LECOMTE","PRUVOST","TELLIER",
        "BAILLY","CORDIER","DESCAMPS","FLAMENT","GODIN","HOUZE","JACQUART","LANGLET","MAILLARD","OGER"]
prenoms_f = ["Louise","Emma","Chantal","Nathalie","Monique","Sarah","Inès","Josiane","Brigitte","Claire","Odile","Manon","Lucie","Sylvie","Anne","Jeanne","Paulette","Céline","Agnès","Yvette"]
prenoms_m = ["Yanis","Paul","Gérard","Bernard","Michel","Thierry","Lucas","René","Alain","Daniel","André","Kevin","Marcel","Hervé","Patrick","Jules","Didier","Roland","Julien","Serge"]
villes = [("59400","Cambrai"),("59267","Proville"),("59161","Escaudœuvres"),("59540","Caudry"),("59157","Beauvois-en-Cambrésis"),("59141","Thun-l'Évêque")]
patients = []
for i in range(260):
    pid = 101 + i
    nom = noms[i % len(noms)]
    sexe = 'F' if i % 2 == 0 else 'M'
    prenom = (prenoms_f if sexe == 'F' else prenoms_m)[(i * 7) % 20]
    an = random.randint(1938, 2004); mois = random.randint(1, 12); jour = random.randint(1, 28)
    cp, ville = random.choice(villes)
    patients.append((pid, nom, prenom, f"{an}-{mois:02d}-{jour:02d}", sexe, f"{random.randint(1,120)} rue {random.choice(['de Paris','Saint-Georges','des Rôtisseurs','Gambetta','de Douai','Victor Hugo','Jean Jaurès'])}", cp, ville))
dispo = {p[0]: -10**6 for p in patients}

DEBUT = -150
sejours = []
import heapq
lits = []
for (ch_id, num, cap, etat, s) in chambres:
    if etat == 'DISPONIBLE':
        for lit in range(cap):
            heapq.heappush(lits, (DEBUT + random.randint(0, 6), ch_id, s, lit))
while lits:
    t, ch_id, s, lit = heapq.heappop(lits)
    if t >= 0:
        continue
    libres = [p for p, dd in dispo.items() if dd <= t]
    if not libres:
        heapq.heappush(lits, (t + 1, ch_id, s, lit)); continue
    pid = random.choice(libres)
    cible = services[s][3]
    duree = random.randint(2, 9) if s != 3 else random.randint(1, 3)
    trou_moy = duree * (1 - cible) / cible
    sortie = t + duree
    en_cours = sortie > 0
    sejours.append((t, None if en_cours else sortie, pid, ch_id))
    dispo[pid] = 10**6 if en_cours else sortie + random.randint(15, 90)
    heapq.heappush(lits, (sortie + round(random.expovariate(1 / trou_moy)) if trou_moy > 0 else sortie, ch_id, s, lit))

def d(rel, heure):
    if rel == 0:
        return f"CONCAT(CURDATE(), ' {heure}')"
    return f"CONCAT(DATE_SUB(CURDATE(), INTERVAL {-rel} DAY), ' {heure}')" if rel < 0 else f"CONCAT(DATE_ADD(CURDATE(), INTERVAL {rel} DAY), ' {heure}')"

out = []
out.append("""
SET NAMES utf8mb4;

CREATE TABLE CHAMBRE (
    id_chambre     INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    numero_chambre VARCHAR(10)      NOT NULL,
    capacite       TINYINT UNSIGNED NOT NULL DEFAULT 1,
    etat           ENUM('DISPONIBLE','MAINTENANCE','FERMEE') NOT NULL DEFAULT 'DISPONIBLE',
    id_service     INT UNSIGNED     NOT NULL,
    CONSTRAINT pk_chambre          PRIMARY KEY (id_chambre),
    CONSTRAINT uq_chambre_service  UNIQUE (id_service, numero_chambre),
    CONSTRAINT fk_chambre_service  FOREIGN KEY (id_service)
        REFERENCES SERVICE (id_service)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT ck_chambre_capacite CHECK (capacite BETWEEN 1 AND 6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE SEJOUR (
    id_sejour        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    date_entree      DATETIME     NOT NULL,
    date_sortie      DATETIME     NULL,
    id_patient       INT UNSIGNED NOT NULL,
    id_chambre       INT UNSIGNED NOT NULL,
    id_pre_admission INT UNSIGNED NULL,
    CONSTRAINT pk_sejour               PRIMARY KEY (id_sejour),
    CONSTRAINT uq_sejour_pre_admission UNIQUE (id_pre_admission),
    CONSTRAINT fk_sejour_patient       FOREIGN KEY (id_patient)
        REFERENCES PATIENT (id_patient)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_sejour_chambre       FOREIGN KEY (id_chambre)
        REFERENCES CHAMBRE (id_chambre)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_sejour_pre_admission FOREIGN KEY (id_pre_admission)
        REFERENCES PRE_ADMISSION (id_pre_admission)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT ck_sejour_dates         CHECK (date_sortie IS NULL OR date_sortie >= date_entree)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX ix_sejour_periode ON SEJOUR (date_entree, date_sortie);
CREATE INDEX ix_sejour_chambre ON SEJOUR (id_chambre);
CREATE INDEX ix_sejour_patient ON SEJOUR (id_patient);


""")
out.append("INSERT INTO CHAMBRE (id_chambre, numero_chambre, capacite, etat, id_service) VALUES\n" +
           ",\n".join(f"    ({c[0]}, '{c[1]}', {c[2]}, '{c[3]}', {c[4]})" for c in chambres) + ";\n")
out.append("INSERT INTO PATIENT (id_patient, nom_usage, nom_naissance, prenom, date_naissance, sexe, adresse, code_postal, ville) VALUES\n" +
           ",\n".join("    ({}, '{}', '{}', '{}', '{}', '{}', '{}', '{}', '{}')".format(p[0], p[1], p[1], p[2].replace("'", "''"), p[3], p[4], p[5].replace("'", "''"), p[6], p[7].replace("'", "''")) for p in patients) + ";\n")
sejours.sort(key=lambda x: (x[0], x[3]))
lignes = []
for (e, s, pid, ch) in sejours:
    he = random.choice(['08:30:00', '09:15:00', '10:00:00', '14:00:00', '16:30:00'])
    hs = random.choice(['10:00:00', '11:30:00', '15:00:00', '17:00:00'])
    lignes.append(f"    ({d(e, he)}, {d(s, hs) if s is not None else 'NULL'}, {pid}, {ch})")
out.append("INSERT INTO SEJOUR (date_entree, date_sortie, id_patient, id_chambre) VALUES\n" + ",\n".join(lignes) + ";\n")
print("\n".join(out))
import sys
print(f"-- {len(chambres)} chambres, {len(patients)} patients, {len(sejours)} sejours", file=sys.stderr)
