<?php
require_once __DIR__ . '/inc/auth.php';

$u = exiger_page('audit');
const PAR_PAGE = 50;
$fil = '<a href="accueil.php">Accueil</a> &rsaquo; <strong>Journal d\'audit</strong>';

if (!journal_disponible()) {
    entete("Journal d'audit", $u, $fil);
    echo '<h1>Journal d\'audit</h1><div class="info">La table <code>JOURNAL_AUDIT</code> n\'existe pas encore : importer <code>sql/06_journal_audit.sql</code>.</div>';
    pied();
    exit;
}

$du = DateTimeImmutable::createFromFormat('!Y-m-d', $_GET['du'] ?? '') ?: new DateTimeImmutable('-6 days midnight');
$au = DateTimeImmutable::createFromFormat('!Y-m-d', $_GET['au'] ?? '') ?: new DateTimeImmutable('today');
$compte = trim($_GET['compte'] ?? '');
$action = $_GET['action'] ?? '';
$resultat = $_GET['resultat'] ?? '';
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = ['j.date_heure >= ?', 'j.date_heure < ?'];
$params = [$du->format('Y-m-d'), $au->modify('+1 day')->format('Y-m-d')];
if ($compte !== '') {
    $where[] = '(c.identifiant = ? OR j.identifiant_saisi = ?)';
    array_push($params, $compte, $compte);
}
if (isset(ACTIONS_AUDIT[$action])) {
    $where[] = 'j.type_action = ?';
    $params[] = $action;
} else {
    $action = '';
}
if (in_array($resultat, ['SUCCES', 'ECHEC', 'REFUS'], true)) {
    $where[] = 'j.resultat = ?';
    $params[] = $resultat;
} else {
    $resultat = '';
}
$from = ' FROM JOURNAL_AUDIT j LEFT JOIN COMPTE c ON c.id_compte = j.id_compte WHERE ' . implode(' AND ', $where);
$select = 'SELECT j.date_heure, j.type_action, j.resultat, j.identifiant_saisi, j.adresse_ip,
                  j.type_objet, j.id_objet, j.id_patient, c.identifiant';

if (isset($_GET['csv'])) {
    $req = bdd()->prepare($select . $from . ' ORDER BY j.date_heure, j.id_journal');
    $req->execute($params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="journal_audit_' . $du->format('Ymd') . '_' . $au->format('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Date / heure', 'Compte', 'Identifiant saisi', 'Action', 'Objet', 'Id objet', 'Patient', 'IP', 'Résultat'], ';');
    while ($l = $req->fetch()) {
        fputcsv($out, [$l['date_heure'], $l['identifiant'], $l['identifiant_saisi'], $l['type_action'],
                       $l['type_objet'], $l['id_objet'], $l['id_patient'], $l['adresse_ip'], $l['resultat']], ';');
    }
    journaliser('EXPORT_JOURNAL', 'SUCCES');
    exit;
}

$req = bdd()->prepare('SELECT COUNT(*)' . $from);
$req->execute($params);
$nb = (int) $req->fetchColumn();
$nb_pages = max(1, (int) ceil($nb / PAR_PAGE));
$page = min($page, $nb_pages);

$req = bdd()->prepare($select . $from . ' ORDER BY j.date_heure DESC, j.id_journal DESC LIMIT ' . PAR_PAGE . ' OFFSET ' . (($page - 1) * PAR_PAGE));
$req->execute($params);
$lignes = $req->fetchAll();

$filtres = ['du' => $du->format('Y-m-d'), 'au' => $au->format('Y-m-d'), 'compte' => $compte, 'action' => $action, 'resultat' => $resultat];
$lien = fn(array $plus) => 'audit.php?' . e(http_build_query($plus + $filtres));
$badges = ['SUCCES' => ['validee', 'Succès'], 'ECHEC' => ['attente', 'Échec'], 'REFUS' => ['sensible', 'Refus']];

entete("Journal d'audit", $u, $fil);
?>
<h1>Journal d'audit &mdash; accès aux données sensibles</h1>
<p class="sous-titre"><span class="us">US-12</span> Profil informaticien admin</p>

<section class="carte">
  <h2>Filtres</h2>
  <form method="get" class="filtres">
    <div class="champ"><label for="du">Du</label><input type="date" id="du" name="du" value="<?= $du->format('Y-m-d') ?>"></div>
    <div class="champ"><label for="au">Au</label><input type="date" id="au" name="au" value="<?= $au->format('Y-m-d') ?>"></div>
    <div class="champ"><label for="compte">Compte</label><input id="compte" name="compte" value="<?= e($compte) ?>" placeholder="Identifiant"></div>
    <div class="champ"><label for="action">Action</label>
      <select id="action" name="action">
        <option value="">Toutes</option>
        <?php foreach (ACTIONS_AUDIT as $code => $lib): ?>
          <option value="<?= $code ?>"<?= $code === $action ? ' selected' : '' ?>><?= e($lib) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="champ"><label for="resultat">Résultat</label>
      <select id="resultat" name="resultat">
        <option value="">Tous</option>
        <?php foreach ($badges as $code => [, $lib]): ?>
          <option value="<?= $code ?>"<?= $code === $resultat ? ' selected' : '' ?>><?= $lib ?></option>
        <?php endforeach; ?>
      </select></div>
    <button type="submit" class="btn-primaire">Filtrer</button>
    <a class="btn btn-secondaire" href="<?= $lien(['csv' => 1]) ?>">Exporter pour le DPO</a>
  </form>
</section>

<section class="carte">
  <h2>Événements (<?= number_format($nb, 0, ',', ' ') ?> &mdash; page <?= $page ?> / <?= $nb_pages ?>)</h2>
  <?php if (!$lignes): ?>
    <p class="note">Aucun événement pour ces filtres.</p>
  <?php else: ?>
  <table>
    <tr><th>Date / heure</th><th>Compte</th><th>Action</th><th>Objet</th><th>Patient</th><th>IP</th><th>Résultat</th></tr>
    <?php foreach ($lignes as $l): [$cls, $lib] = $badges[$l['resultat']]; ?>
    <tr>
      <td><?= e(date('d/m/Y H:i', strtotime($l['date_heure']))) ?></td>
      <td><?= $l['identifiant'] !== null ? e($l['identifiant']) : '<em>' . e($l['identifiant_saisi'] ?? '?') . ' (saisi)</em>' ?></td>
      <td><?= e($l['type_action']) ?></td>
      <td><?= $l['type_objet'] ? e($l['type_objet'] . ($l['id_objet'] !== null ? ' #' . $l['id_objet'] : '')) : '&mdash;' ?></td>
      <td><?= $l['id_patient'] !== null ? '#' . (int) $l['id_patient'] : '&mdash;' ?></td>
      <td><?= e($l['adresse_ip'] ?? '') ?></td>
      <td><span class="badge <?= $cls ?>"><?= $lib ?></span></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php if ($nb_pages > 1): ?>
  <div class="actions">
    <?php if ($page > 1): ?><a class="btn btn-secondaire" href="<?= $lien(['page' => $page - 1]) ?>">&larr; Plus récents</a><?php endif; ?>
    <?php if ($page < $nb_pages): ?><a class="btn btn-secondaire" href="<?= $lien(['page' => $page + 1]) ?>">Plus anciens &rarr;</a><?php endif; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
  <p class="note">Lecture seule. Durée de conservation à fixer avec le DPO (repère CNIL : 6 mois à 1 an).</p>
</section>
<?php pied();
