<?php
require_once __DIR__ . '/inc/auth.php';

$u = exiger_page('prise-en-charge');
$id = (int) ($_GET['id'] ?? 0);
$fil_base = '<a href="accueil.php">Accueil</a> &rsaquo; ';

const BADGES_PEC = [
    'EN_ATTENTE' => ['attente', 'À valider'],
    'VALIDEE'    => ['validee', 'Validée'],
    'REFUSEE'    => ['sensible', 'Refusée'],
];

if ($id === 0) {
    $filtre = $_GET['pec'] ?? 'EN_ATTENTE';
    $sql = "SELECT pa.id_pre_admission, pa.date_hospitalisation_prevue, pa.statut, pa.statut_prise_en_charge,
                   p.nom_usage, p.prenom, p.num_secu, s.libelle_service,
                   COUNT(pm.id_mutuelle) AS nb_mutuelles
            FROM PRE_ADMISSION pa
            JOIN PATIENT p ON p.id_patient = pa.id_patient
            JOIN SERVICE s ON s.id_service = pa.id_service
            LEFT JOIN PATIENT_MUTUELLE pm ON pm.id_patient = p.id_patient
            WHERE pa.statut <> 'ANNULEE'";
    $params = [];
    if (isset(BADGES_PEC[$filtre])) {
        $sql .= ' AND pa.statut_prise_en_charge = ?';
        $params[] = $filtre;
    } else {
        $filtre = 'TOUS';
    }
    $sql .= ' GROUP BY pa.id_pre_admission ORDER BY pa.date_hospitalisation_prevue';
    $req = bdd()->prepare($sql);
    $req->execute($params);
    $lignes = $req->fetchAll();

    entete('Prise en charge', $u, $fil_base . '<strong>Validation prise en charge</strong>');
    ?>
<h1>Validation de la prise en charge</h1>
<p class="sous-titre"><span class="us">US-07</span><span class="us">US-08</span> Toute la clinique &middot; <?= count($lignes) ?> dossier(s)</p>

<section class="carte">
  <form method="get" class="filtres">
    <div class="champ"><label for="pec">Décision</label>
      <select id="pec" name="pec">
        <option value="EN_ATTENTE"<?= $filtre === 'EN_ATTENTE' ? ' selected' : '' ?>>À valider</option>
        <option value="VALIDEE"<?= $filtre === 'VALIDEE' ? ' selected' : '' ?>>Validées</option>
        <option value="REFUSEE"<?= $filtre === 'REFUSEE' ? ' selected' : '' ?>>Refusées</option>
        <option value="TOUS"<?= $filtre === 'TOUS' ? ' selected' : '' ?>>Toutes</option>
      </select></div>
    <button type="submit" class="btn-primaire">Filtrer</button>
  </form>
</section>

<section class="carte">
  <?php if (!$lignes): ?>
    <p class="note">Aucun dossier pour ce filtre.</p>
  <?php else: ?>
  <table>
    <tr><th>N°</th><th>Patient</th><th>Service</th><th>Hospitalisation</th><th>NIR</th><th>Mutuelle</th><th>Prise en charge</th><th></th></tr>
    <?php foreach ($lignes as $l): [$cls, $lib] = BADGES_PEC[$l['statut_prise_en_charge']]; ?>
    <tr>
      <td>PA-<?= sprintf('%04d', $l['id_pre_admission']) ?></td>
      <td><?= e($l['nom_usage'] . ' ' . $l['prenom']) ?></td>
      <td><?= e($l['libelle_service']) ?></td>
      <td><?= e(date_fr($l['date_hospitalisation_prevue'])) ?></td>
      <td><?= $l['num_secu'] ? '<span class="badge validee">Oui</span>' : '<span class="badge sensible">Non</span>' ?></td>
      <td><?= $l['nb_mutuelles'] ? '<span class="badge validee">Oui</span>' : '<span class="badge sensible">Non</span>' ?></td>
      <td><span class="badge <?= $cls ?>"><?= $lib ?></span></td>
      <td><a class="btn btn-secondaire" href="prise-en-charge.php?id=<?= (int) $l['id_pre_admission'] ?>">Ouvrir</a></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</section>
<?php
    pied();
    exit;
}

function charger_dossier(int $id): ?array
{
    $req = bdd()->prepare(
        "SELECT pa.*, p.nom_usage, p.prenom, p.date_naissance, p.adresse, p.code_postal, p.ville, p.num_secu,
                s.libelle_service, pc.nom AS createur_nom, pc.prenom AS createur_prenom,
                pv.nom AS valideur_nom, pv.prenom AS valideur_prenom
         FROM PRE_ADMISSION pa
         JOIN PATIENT p    ON p.id_patient = pa.id_patient
         JOIN SERVICE s    ON s.id_service = pa.id_service
         JOIN COMPTE cc    ON cc.id_compte = pa.id_compte_createur
         JOIN PERSONNEL pc ON pc.id_personnel = cc.id_personnel
         LEFT JOIN COMPTE cv    ON cv.id_compte = pa.id_compte_valideur
         LEFT JOIN PERSONNEL pv ON pv.id_personnel = cv.id_personnel
         WHERE pa.id_pre_admission = ?"
    );
    $req->execute([$id]);
    return $req->fetch() ?: null;
}

$pa = charger_dossier($id);
if (!$pa) {
    http_response_code(404);
    entete('Dossier introuvable', $u, $fil_base . '<a href="prise-en-charge.php">Prise en charge</a>');
    echo '<div class="erreur">Pré-admission introuvable.</div><p><a href="prise-en-charge.php">Retour à la liste</a></p>';
    pied();
    exit;
}

$req = bdd()->prepare(
    'SELECT m.nom_mutuelle, pm.num_adherent, pm.date_fin_droits
     FROM PATIENT_MUTUELLE pm JOIN MUTUELLE m ON m.id_mutuelle = pm.id_mutuelle
     WHERE pm.id_patient = ? ORDER BY m.nom_mutuelle'
);
$req->execute([$pa['id_patient']]);
$mutuelles = $req->fetchAll();

$hospit = $pa['date_hospitalisation_prevue'];
$mutuelles_valides = array_filter($mutuelles, fn($m) => $m['date_fin_droits'] === null || $m['date_fin_droits'] >= $hospit);
$blocages = [];
if (!$pa['num_secu']) {
    $blocages[] = 'le numéro de sécurité sociale (NIR) n\'est pas renseigné';
}
if (!$mutuelles) {
    $blocages[] = 'aucune mutuelle n\'est rattachée au patient';
} elseif (!$mutuelles_valides) {
    $blocages[] = 'les droits mutuelle se terminent avant la date d\'hospitalisation';
}
$decidable = $pa['statut'] !== 'ANNULEE' && $pa['statut_prise_en_charge'] === 'EN_ATTENTE';

$erreurs = [];
$commentaire = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $decision = $_POST['decision'] ?? '';
    $commentaire = trim($_POST['commentaire'] ?? '');
    if (!verifier_csrf()) {
        $erreurs[] = 'Session expirée, merci de recommencer.';
    } elseif (!$decidable) {
        $erreurs[] = 'Ce dossier n\'attend plus de décision.';
    } elseif (!in_array($decision, ['VALIDEE', 'REFUSEE'], true)) {
        $erreurs[] = 'Décision inconnue.';
    } elseif (mb_strlen($commentaire) > 255) {
        $erreurs[] = 'Le commentaire est limité à 255 caractères.';
    } elseif ($decision === 'REFUSEE' && $commentaire === '') {
        $erreurs[] = 'Le commentaire est obligatoire pour un refus.';
    } elseif ($decision === 'VALIDEE' && $blocages) {
        $erreurs[] = 'Validation impossible : ' . implode(' ; ', $blocages) . '.';
    } else {
        $maj = bdd()->prepare(
            "UPDATE PRE_ADMISSION
             SET statut_prise_en_charge = ?, id_compte_valideur = ?, date_validation = NOW(),
                 commentaire_validation = ?
             WHERE id_pre_admission = ? AND statut_prise_en_charge = 'EN_ATTENTE'"
        );
        $maj->execute([$decision, $u['id_compte'], $commentaire === '' ? null : $commentaire, $id]);
        if ($maj->rowCount() === 1) {
            journaliser('VALIDATION_PEC', 'SUCCES', ['type_objet' => 'PRE_ADMISSION', 'id_objet' => $id, 'id_patient' => (int) $pa['id_patient']]);
            header('Location: prise-en-charge.php?id=' . $id . '&ok=1');
            exit;
        }
        $erreurs[] = 'Une décision a déjà été prise sur ce dossier entre-temps.';
        $pa = charger_dossier($id);
        $decidable = false;
    }
}

$num = 'PA-' . sprintf('%04d', $id);
[$cls, $lib] = BADGES_PEC[$pa['statut_prise_en_charge']];

entete('Prise en charge ' . $num, $u, $fil_base . '<a href="prise-en-charge.php">Prise en charge</a> &rsaquo; <strong>' . $num . '</strong>');
?>
<h1>Validation de la prise en charge &mdash; <?= $num ?></h1>
<p class="sous-titre"><span class="us">US-08</span> Profil département administratif</p>

<?php if (isset($_GET['ok'])): ?><div class="succes">Décision enregistrée.</div><?php endif; ?>
<?php if ($erreurs): ?><div class="erreur"><?= implode('<br>', array_map('e', $erreurs)) ?></div><?php endif; ?>

<div class="bandeau-patient">
  <div><span>Patient</span><strong><?= e($pa['nom_usage'] . ' ' . $pa['prenom']) ?></strong></div>
  <div><span>Né(e) le</span><strong><?= e(date_fr($pa['date_naissance'])) ?></strong></div>
  <div><span>Service</span><strong><?= e($pa['libelle_service']) ?></strong></div>
  <div><span>Hospitalisation prévue</span><strong><?= e(date_fr($hospit)) ?></strong></div>
  <div><span>Créée par</span><strong><?= e($pa['createur_prenom'] . ' ' . $pa['createur_nom'] . ' · ' . date_fr($pa['date_creation'])) ?></strong></div>
  <div><span>Prise en charge</span><strong><span class="badge <?= $cls ?>"><?= $lib ?></span></strong></div>
</div>

<section class="carte">
  <h2>Pré-admission <span class="badge sensible">Lecture seule</span></h2>
  <div class="grille">
    <div class="champ"><label>Motif d'hospitalisation</label><input value="<?= e($pa['motif']) ?>" readonly></div>
    <div class="champ"><label>Adresse</label><input value="<?= e($pa['adresse'] . ', ' . $pa['code_postal'] . ' ' . $pa['ville']) ?>" readonly></div>
  </div>
</section>

<section class="carte">
  <h2>Éléments de couverture à vérifier <span class="badge sensible">Lecture seule</span></h2>
  <table>
    <tr><th>Élément</th><th>Valeur</th><th>Contrôle</th></tr>
    <tr><td>NIR</td><td><?= $pa['num_secu'] ? e(chunk_split($pa['num_secu'], 3, ' ')) : '&mdash;' ?></td>
      <td><?= $pa['num_secu'] ? '<span class="badge validee">Renseigné</span>' : '<span class="badge sensible">Manquant</span>' ?></td></tr>
    <?php if (!$mutuelles): ?>
    <tr><td>Mutuelle</td><td>&mdash;</td><td><span class="badge sensible">Aucune</span></td></tr>
    <?php endif; ?>
    <?php foreach ($mutuelles as $m): $ok = $m['date_fin_droits'] === null || $m['date_fin_droits'] >= $hospit; ?>
    <tr><td>Mutuelle</td><td><?= e($m['nom_mutuelle'] . ' — ' . $m['num_adherent']) ?></td><td><span class="badge validee">Renseignée</span></td></tr>
    <tr><td>Fin des droits</td><td><?= $m['date_fin_droits'] ? e(date_fr($m['date_fin_droits'])) : 'Sans limite' ?></td>
      <td><?= $ok ? '<span class="badge validee">Valide à la date d\'hospitalisation</span>' : '<span class="badge sensible">Expirée avant l\'hospitalisation</span>' ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>

<section class="carte">
  <h2>Médical</h2>
  <div class="masque">Volet médical réservé au profil <strong>Médecin</strong> &mdash; non accessible depuis ce profil.</div>
</section>

<section class="carte">
  <h2>Décision</h2>
  <?php if ($pa['statut'] === 'ANNULEE'): ?>
    <div class="info">Pré-admission annulée : aucune décision à prendre.</div>
  <?php elseif (!$decidable): ?>
    <div class="grille">
      <div class="champ"><label>Décision</label><input value="<?= e($lib) ?>" readonly></div>
      <div class="champ"><label>Valideur / date</label><input value="<?= e($pa['valideur_prenom'] . ' ' . $pa['valideur_nom'] . ' — ' . date_fr($pa['date_validation'])) ?>" readonly></div>
      <?php if ($pa['commentaire_validation']): ?>
      <div class="champ large"><label>Commentaire</label><textarea readonly><?= e($pa['commentaire_validation']) ?></textarea></div>
      <?php endif; ?>
    </div>
    <p class="note">Une décision enregistrée n'est pas modifiable depuis l'écran (traçabilité).</p>
  <?php else: ?>
    <?php if ($blocages): ?>
      <div class="erreur">Validation impossible : <?= e(implode(' ; ', $blocages)) ?>.
        La secrétaire médicale du service <?= e($pa['libelle_service']) ?> doit d'abord compléter la couverture (US-03).
        Un refus motivé reste possible.</div>
    <?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(jeton_csrf()) ?>">
      <div class="grille">
        <div class="champ"><label>Valideur / date</label><input value="<?= e($u['prenom'] . ' ' . $u['nom'] . ' — ' . date('d/m/Y') . ' (automatique)') ?>" readonly></div>
        <div class="champ large"><label for="commentaire">Commentaire (obligatoire en cas de refus)</label>
          <textarea id="commentaire" name="commentaire" maxlength="255" placeholder="Ex : droits mutuelle expirés, attestation à fournir"><?= e($commentaire) ?></textarea></div>
      </div>
      <div class="actions">
        <a class="btn btn-secondaire" href="prise-en-charge.php">Retour à la liste</a>
        <button type="submit" name="decision" value="REFUSEE" class="btn-danger">Refuser</button>
        <button type="submit" name="decision" value="VALIDEE" class="btn-primaire"<?= $blocages ? ' disabled' : '' ?>>Valider la prise en charge</button>
      </div>
    </form>
  <?php endif; ?>
</section>
<?php pied();
