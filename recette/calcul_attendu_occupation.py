import re, sys
from pathlib import Path

SQL = Path(__file__).resolve().parent.parent / 'sql' / '05_chambres_sejours.sql'
SERVICES = {2: 'Neurologie', 3: 'Radiologie', 4: 'Chirurgie'}

def charger():
    t = SQL.read_text(encoding='utf-8')
    chambres = {int(m[1]): dict(num=m[2], lits=int(m[3]), etat=m[4], service=int(m[5]))
                for m in re.finditer(r"\((\d+), '(\d+)', (\d), '(\w+)', (\d)\)", t)}
    decalage = lambda s: None if s.strip() == 'NULL' else -int(m[1]) if (m := re.search(r'INTERVAL (\d+) DAY', s)) else 0
    sejours = []
    for ligne in t[t.index('INSERT INTO SEJOUR'):].splitlines()[1:]:
        ligne = ligne.strip()
        if not ligne.startswith('(CONCAT'):
            break
        entree, reste = re.split(r", (?=CONCAT|NULL)", ligne[1:], maxsplit=1)
        m = re.match(r"(CONCAT\(.*?' \d\d:\d\d:\d\d'\)|NULL), (\d+), (\d+)\)", reste)
        sejours.append((decalage(entree), decalage(m[1]), int(m[3])))
    return chambres, sejours

def calculer(debut, fin):
    chambres, sejours = charger()
    jours, fin_exclue = fin - debut + 1, fin + 1
    res = {}
    for sid, nom in SERVICES.items():
        dispo = [c for c in chambres.values() if c['service'] == sid and c['etat'] == 'DISPONIBLE']
        ids = {i for i, c in chambres.items() if c in dispo}
        lits = sum(c['lits'] for c in dispo)
        occ = sum(max(0, min(s if s is not None else fin_exclue, fin_exclue) - max(e, debut))
                  for e, s, ch in sejours if ch in ids)
        res[nom] = (len(dispo), lits, lits * jours, occ)
    return jours, res

if __name__ == '__main__':
    d, f = (int(x) for x in sys.argv[1:3]) if len(sys.argv) >= 3 else (-7, -1)
    jours, res = calculer(d, f)
    print(f"Période J{d:+d} -> J{f:+d} : {jours} jour(s)")
    print(f"{'Service':<12}{'Chambres':>9}{'Lits':>6}{'Dispo':>8}{'Occupés':>9}{'Taux':>9}")
    tot = [0, 0, 0, 0]
    for nom, (ch, lits, dispo, occ) in sorted(res.items(), key=lambda x: x[0]):
        print(f"{nom:<12}{ch:>9}{lits:>6}{dispo:>8}{occ:>9}{100 * occ / dispo:>8.1f}%")
        tot = [a + b for a, b in zip(tot, (ch, lits, dispo, occ))]
    print(f"{'Total':<12}{tot[0]:>9}{tot[1]:>6}{tot[2]:>8}{tot[3]:>9}{100 * tot[3] / tot[2]:>8.1f}%")
