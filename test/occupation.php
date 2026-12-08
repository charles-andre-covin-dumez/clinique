<?php
require_once __DIR__ . '/inc/auth.php';

$u = exiger_page('occupation');
const SEUIL_ALERTE = 85.0;

$aujourdhui = new DateTimeImmutable('today');
$raccourcis = [
    'mois-precedent'      => 'Mois précédent',
    'trimestre-precedent' => 'Trimestre précédent',
    'annee-en-cours'      => 'Année en cours',
    'libre'               => 'Période libre',
];
$raccourci = $_GET['raccourci'] ?? 'mois-precedent';
if (!isset($raccourcis[$raccourci])) {
    $raccourci = 'libre';
}

$erreur = '';
switch ($raccourci) {
    case 'mois-precedent':
        $debut = $aujourdhui->modify('first day of last month');
        $fin = $aujourdhui->modify('last day of last month');
        break;
    case 'trimestre-precedent':
        $t = intdiv((int) $aujourdhui->format('n') - 1, 3);
        $debut = $aujourdhui->setDate((int) $aujourdhui->format('Y'), $t * 3 + 1, 1)->modify('-3 months');
        $fin = $debut->modify('+3 months -1 day');
        break;
    case 'annee-en-cours':
        $debut = $aujourdhui->setDate((int) $aujourdhui->format('Y'), 1, 1);
        $fin = $aujourdhui;
        break;
    default:
        $debut = DateTimeImmutable::createFromFormat('!Y-m-d', $_GET['du'] ?? '') ?: null;
        $fin = DateTimeImmutable::createFromFormat('!Y-m-d', $_GET['au'] ?? '') ?: null;
        if (!$debut || !$fin) {
            $erreur = 'Saisissez une date de début et une date de fin valides.';
        } elseif ($fin < $debut) {
            $erreur = 'La date de fin doit être postérieure ou égale à la date de début.';
        } elseif ($debut->diff($fin)->days > 366) {
            $erreur = 'La période est limitée à un an.';
        }
}

$services = bdd()->query("SELECT id_service, libelle_service FROM SERVICE WHERE type_service = 'MEDICAL' ORDER BY libelle_service")->fetchAll();
$id_service = (int) ($_GET['service'] ?? 0);
if ($id_service && !in_array($id_service, array_map('intval', array_column($services, 'id_service')), true)) {
    $id_service = 0;
}

$resultats = [];
$total = ['chambres' => 0, 'lits' => 0, 'dispo' => 0, 'occupes' => 0];
$nb_jours = 0;

if (!$erreur) {
    $nb_jours = $debut->diff($fin)->days + 1;
    $d = $debut->format('Y-m-d');
    $f1 = $fin->modify('+1 day')->format('Y-m-d');

    $capacite = bdd()->query(
        "SELECT id_service, COUNT(*) AS chambres, SUM(capacite) AS lits
         FROM CHAMBRE WHERE etat = 'DISPONIBLE' GROUP BY id_service"
    )->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

    $req = bdd()->prepare(
        "SELECT c.id_service,
                SUM(GREATEST(0, DATEDIFF(
                    LEAST(COALESCE(DATE(se.date_sortie), ?), ?),
                    GREATEST(DATE(se.date_entree), ?)
                ))) AS occupes
         FROM SEJOUR se JOIN CHAMBRE c ON c.id_chambre = se.id_chambre
         WHERE c.etat = 'DISPONIBLE'
           AND se.date_entree < ?
           AND (se.date_sortie IS NULL OR se.date_sortie > ?)
         GROUP BY c.id_service"
    );
    $req->execute([$f1, $f1, $d, $f1, $d]);
    $occupation = $req->fetchAll(PDO::FETCH_KEY_PAIR);

    foreach ($services as $s) {
        $sid = (int) $s['id_service'];
        if ($id_service && $sid !== $id_service) {
            continue;
        }
        $lits = (int) ($capacite[$sid]['lits'] ?? 0);
        $r = [
            'service'  => $s['libelle_service'],
            'chambres' => (int) ($capacite[$sid]['chambres'] ?? 0),
            'lits'     => $lits,
            'dispo'    => $lits * $nb_jours,
            'occupes'  => (int) ($occupation[$sid] ?? 0),
        ];
        $r['taux'] = $r['dispo'] ? 100 * $r['occupes'] / $r['dispo'] : null;
        $resultats[] = $r;
        foreach ($total as $k => $_) {
            $total[$k] += $r[$k];
        }
    }
    $total['taux'] = $total['dispo'] ? 100 * $total['occupes'] / $total['dispo'] : null;
}

function pct(?float $t): string
{
    return $t === null ? '—' : number_format($t, 1, ',', ' ') . ' %';
}

if (isset($_GET['csv']) && !$erreur) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="taux_occupation_' . $debut->format('Ymd') . '_' . $fin->format('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Période', $debut->format('d/m/Y') . ' - ' . $fin->format('d/m/Y')], ';');
    fputcsv($out, ['Service', 'Chambres', 'Lits', 'Jours-lits disponibles', 'Jours-lits occupés', 'Taux (%)'], ';');
    foreach (array_merge($resultats, [['service' => 'Total'] + $total]) as $r) {
        fputcsv($out, [$r['service'], $r['chambres'], $r['lits'], $r['dispo'], $r['occupes'],
                       $r['taux'] === null ? '' : number_format($r['taux'], 1, ',', '')], ';');
    }
    exit;
}

$params_csv = http_build_query(['raccourci' => $raccourci, 'du' => $debut ? $debut->format('Y-m-d') : '',
                                'au' => $fin ? $fin->format('Y-m-d') : '', 'service' => $id_service, 'csv' => 1]);

entete("Taux d'occupation", $u, '<a href="accueil.php">Accueil</a> &rsaquo; <strong>Taux d\'occupation</strong>');
?>
<h1>Taux d'occupation des chambres par service</h1>
<p class="sous-titre"><span class="us">US-09</span> Profil département administratif</p>

<section class="carte">
  <h2>Période d'analyse</h2>
  <form method="get" class="filtres">
    <div class="champ"><label for="raccourci">Raccourci</label>
      <select id="raccourci" name="raccourci">
        <?php foreach ($raccourcis as $code => $lib): ?>
          <option value="<?= $code ?>"<?= $code === $raccourci ? ' selected' : '' ?>><?= $lib ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="champ"><label for="du">Du</label><input type="date" id="du" name="du" value="<?= $debut ? $debut->format('Y-m-d') : e($_GET['du'] ?? '') ?>"></div>
    <div class="champ"><label for="au">Au</label><input type="date" id="au" name="au" value="<?= $fin ? $fin->format('Y-m-d') : e($_GET['au'] ?? '') ?>"></div>
    <div class="champ"><label for="service">Service</label>
      <select id="service" name="service">
        <option value="0">Tous les services médicaux</option>
        <?php foreach ($services as $s): ?>
          <option value="<?= (int) $s['id_service'] ?>"<?= (int) $s['id_service'] === $id_service ? ' selected' : '' ?>><?= e($s['libelle_service']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <button type="submit" class="btn-primaire">Calculer</button>
    <?php if (!$erreur): ?><a class="btn btn-secondaire" href="occupation.php?<?= e($params_csv) ?>">Exporter (CSV)</a><?php endif; ?>
  </form>
  <p class="note">Les dates ne sont prises en compte qu'avec le raccourci « Période libre ».</p>
</section>

<?php if ($erreur): ?>
  <div class="erreur"><?= e($erreur) ?></div>
<?php else: ?>
<div class="kpi">
  <div><span>Période</span><strong style="font-size:16px"><?= $debut->format('d/m') ?> &rarr; <?= $fin->format('d/m/Y') ?></strong></div>
  <div><span>Nombre de jours</span><strong><?= $nb_jours ?></strong></div>
  <div><span>Lits</span><strong><?= $total['lits'] ?></strong></div>
  <div><span>Taux <?= $id_service ? 'du service' : 'global' ?></span><strong><?= pct($total['taux']) ?></strong></div>
</div>

<section class="carte">
  <h2>Résultat par service</h2>
  <table>
    <tr><th>Service</th><th>Chambres</th><th>Lits</th><th>Jours-lits disponibles</th><th>Jours-lits occupés</th><th>Taux</th><th style="width:22%"></th></tr>
    <?php foreach ($resultats as $r): ?>
    <tr>
      <td><?= e($r['service']) ?></td><td><?= $r['chambres'] ?></td><td><?= $r['lits'] ?></td>
      <td><?= $r['dispo'] ?></td><td><?= $r['occupes'] ?></td>
      <td><strong><?= pct($r['taux']) ?></strong></td>
      <td><?php if ($r['taux'] !== null): ?><div class="barre"><span class="<?= $r['taux'] >= SEUIL_ALERTE ? 'haut' : '' ?>" style="width:<?= min(100, round($r['taux'], 1)) ?>%"></span></div><?php endif; ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$id_service): ?>
    <tr><th>Total</th><th><?= $total['chambres'] ?></th><th><?= $total['lits'] ?></th><th><?= $total['dispo'] ?></th><th><?= $total['occupes'] ?></th><th><?= pct($total['taux']) ?></th><th></th></tr>
    <?php endif; ?>
  </table>
  <p class="note">Taux = jours-lits occupés / (lits &times; jours de la période), calculé à partir des séjours (entrée / sortie)
    recoupés avec la période. Seuil d'alerte en rouge : &ge; <?= number_format(SEUIL_ALERTE, 0) ?> %.</p>
</section>
<?php endif; ?>

<?php pied();
