<?php
require_once __DIR__ . '/inc/auth.php';

$u = exiger_page('volet-medical');
$id = (int) ($_GET['id'] ?? 0);
$fil_base = '<a href="accueil.php">Accueil</a> &rsaquo; ';

const CONCLUSIONS = [
    'FAVORABLE'         => 'Favorable',
    'FAVORABLE_RESERVE' => 'Favorable sous réserve',
    'DEFAVORABLE'       => 'Défavorable',
];
const TAILLE_MAX_TEXTE = 5000;

if ($id === 0) {
    $req = bdd()->prepare(
        "SELECT pa.id_pre_admission, pa.date_hospitalisation_prevue, pa.motif, pa.statut,
                p.nom_usage, p.prenom, v.statut_volet
         FROM PRE_ADMISSION pa
         JOIN PATIENT p ON p.id_patient = pa.id_patient
         LEFT JOIN VOLET_MEDICAL v ON v.id_pre_admission = pa.id_pre_admission
         WHERE pa.id_service = ? AND pa.statut <> 'ANNULEE'
         ORDER BY pa.date_hospitalisation_prevue"
    );
    $req->execute([$u['id_service']]);
    $lignes = $req->fetchAll();

    entete('Volet médical', $u, $fil_base . '<strong>Volet médical</strong>');
    ?>
<h1>Volet médical</h1>
<p class="sous-titre"><span class="us">US-05</span><span class="us">US-06</span>
  Service <?= e($u['libelle_service']) ?> uniquement &middot; <?= count($lignes) ?> dossier(s)</p>
<section class="carte">
  <?php if (!$lignes): ?>
    <p class="note">Aucune pré-admission à traiter dans votre service.</p>
  <?php else: ?>
  <table>
    <tr><th>N°</th><th>Patient</th><th>Hospitalisation</th><th>Motif</th><th>Volet médical</th><th></th></tr>
    <?php foreach ($lignes as $l): ?>
    <tr>
      <td>PA-<?= sprintf('%04d', $l['id_pre_admission']) ?></td>
      <td><?= e($l['nom_usage'] . ' ' . $l['prenom']) ?></td>
      <td><?= e(date_fr($l['date_hospitalisation_prevue'])) ?></td>
      <td><?= e($l['motif']) ?></td>
      <td><?php if ($l['statut_volet'] === 'VALIDE'): ?><span class="badge validee">Validé</span>
          <?php elseif ($l['statut_volet'] === 'BROUILLON'): ?><span class="badge attente">Brouillon</span>
          <?php else: ?><span class="badge attente">À compléter</span><?php endif; ?></td>
      <td><a class="btn btn-secondaire" href="volet-medical.php?id=<?= (int) $l['id_pre_admission'] ?>">Ouvrir</a></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</section>
<?php
    pied();
    exit;
}

$req = bdd()->prepare(
    "SELECT pa.*, p.nom_usage, p.prenom, p.date_naissance, p.adresse, p.code_postal, p.ville,
            s.libelle_service, pc.nom AS createur_nom, pc.prenom AS createur_prenom
     FROM PRE_ADMISSION pa
     JOIN PATIENT p   ON p.id_patient = pa.id_patient
     JOIN SERVICE s   ON s.id_service = pa.id_service
     JOIN COMPTE c    ON c.id_compte = pa.id_compte_createur
     JOIN PERSONNEL pc ON pc.id_personnel = c.id_personnel
     WHERE pa.id_pre_admission = ?"
);
$req->execute([$id]);
$pa = $req->fetch();

if (!$pa || (int) $pa['id_service'] !== (int) $u['id_service']) {
    journaliser('CONSULTATION_VOLET_MEDICAL', 'REFUS', [
        'type_objet' => 'PRE_ADMISSION', 'id_objet' => $id,
        'id_patient' => $pa ? (int) $pa['id_patient'] : null,
    ]);
    http_response_code(403);
    entete('Accès refusé', $u, $fil_base . '<a href="volet-medical.php">Volet médical</a>');
    echo '<div class="erreur"><strong>Accès refusé.</strong> Ce dossier n\'existe pas ou n\'appartient pas à votre service.</div>';
    echo '<p><a href="volet-medical.php">Retour à la liste</a></p>';
    pied();
    exit;
}
$id_patient = (int) $pa['id_patient'];
$modifiable = $pa['statut'] !== 'ANNULEE';

$erreurs = [];
$saisie = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if (!verifier_csrf()) {
        $erreurs[] = 'Session expirée, merci de recommencer.';
    } elseif (!$modifiable) {
        $erreurs[] = 'Pré-admission annulée : le volet médical n\'est plus modifiable.';
    } elseif ($action === 'ajout_allergie') {
        $id_allergie = (int) ($_POST['id_allergie'] ?? 0);
        $precision = trim($_POST['precision'] ?? '');
        $ok = bdd()->prepare('SELECT 1 FROM ALLERGIE WHERE id_allergie = ?');
        $ok->execute([$id_allergie]);
        if (!$ok->fetchColumn()) {
            $erreurs[] = 'Choisissez une allergie dans le référentiel.';
        } elseif (mb_strlen($precision) > 255) {
            $erreurs[] = 'La précision est limitée à 255 caractères.';
        } else {
            bdd()->prepare(
                'INSERT INTO PATIENT_ALLERGIE (id_patient, id_allergie, precision_allergie) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE precision_allergie = VALUES(precision_allergie)'
            )->execute([$id_patient, $id_allergie, $precision === '' ? null : $precision]);
            journaliser('MODIF_VOLET_MEDICAL', 'SUCCES', ['type_objet' => 'PATIENT_ALLERGIE', 'id_objet' => $id_allergie, 'id_patient' => $id_patient]);
            header('Location: volet-medical.php?id=' . $id . '&ok=allergie#allergies');
            exit;
        }
    } elseif ($action === 'retirer_allergie') {
        bdd()->prepare('DELETE FROM PATIENT_ALLERGIE WHERE id_patient = ? AND id_allergie = ?')
             ->execute([$id_patient, (int) ($_POST['id_allergie'] ?? 0)]);
        journaliser('MODIF_VOLET_MEDICAL', 'SUCCES', ['type_objet' => 'PATIENT_ALLERGIE', 'id_objet' => (int) ($_POST['id_allergie'] ?? 0), 'id_patient' => $id_patient]);
        header('Location: volet-medical.php?id=' . $id . '&ok=allergie#allergies');
        exit;
    } elseif (in_array($action, ['brouillon', 'valider'], true)) {
        $saisie = [];
        foreach (['antecedents', 'traitements_en_cours', 'avis_preoperatoire'] as $champ) {
            $v = trim($_POST[$champ] ?? '');
            if (mb_strlen($v) > TAILLE_MAX_TEXTE) {
                $erreurs[$champ] = 'Texte limité à ' . TAILLE_MAX_TEXTE . ' caractères.';
            }
            $saisie[$champ] = $v === '' ? null : $v;
        }
        $saisie['conclusion'] = isset(CONCLUSIONS[$_POST['conclusion'] ?? '']) ? $_POST['conclusion'] : null;
        if ($action === 'valider') {
            if ($saisie['avis_preoperatoire'] === null) {
                $erreurs['avis_preoperatoire'] = 'L\'avis pré-opératoire est obligatoire pour valider.';
            }
            if ($saisie['conclusion'] === null) {
                $erreurs['conclusion'] = 'Choisissez une conclusion pour valider.';
            }
        }
        if (!$erreurs) {
            bdd()->prepare(
                'INSERT INTO VOLET_MEDICAL (antecedents, traitements_en_cours, avis_preoperatoire, conclusion,
                                            statut_volet, id_pre_admission, id_compte_auteur)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE antecedents = VALUES(antecedents),
                     traitements_en_cours = VALUES(traitements_en_cours),
                     avis_preoperatoire = VALUES(avis_preoperatoire), conclusion = VALUES(conclusion),
                     statut_volet = VALUES(statut_volet), id_compte_auteur = VALUES(id_compte_auteur),
                     date_saisie = NOW()'
            )->execute([
                $saisie['antecedents'], $saisie['traitements_en_cours'], $saisie['avis_preoperatoire'],
                $saisie['conclusion'], $action === 'valider' ? 'VALIDE' : 'BROUILLON', $id, $u['id_compte'],
            ]);
            journaliser('MODIF_VOLET_MEDICAL', 'SUCCES', ['type_objet' => 'PRE_ADMISSION', 'id_objet' => $id, 'id_patient' => $id_patient]);
            header('Location: volet-medical.php?id=' . $id . '&ok=' . $action);
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    journaliser('CONSULTATION_VOLET_MEDICAL', 'SUCCES', ['type_objet' => 'PRE_ADMISSION', 'id_objet' => $id, 'id_patient' => $id_patient]);
}

$req = bdd()->prepare(
    'SELECT v.*, pe.nom AS auteur_nom, pe.prenom AS auteur_prenom
     FROM VOLET_MEDICAL v
     JOIN COMPTE c ON c.id_compte = v.id_compte_auteur
     JOIN PERSONNEL pe ON pe.id_personnel = c.id_personnel
     WHERE v.id_pre_admission = ?'
);
$req->execute([$id]);
$volet = $req->fetch() ?: null;
$valeurs = $saisie ?? ($volet ?: ['antecedents' => null, 'traitements_en_cours' => null, 'avis_preoperatoire' => null, 'conclusion' => null]);

$req = bdd()->prepare(
    'SELECT a.id_allergie, a.libelle_allergie, pa.precision_allergie
     FROM PATIENT_ALLERGIE pa JOIN ALLERGIE a ON a.id_allergie = pa.id_allergie
     WHERE pa.id_patient = ? ORDER BY a.libelle_allergie'
);
$req->execute([$id_patient]);
$allergies = $req->fetchAll();
$deja = array_column($allergies, 'id_allergie');
$referentiel = array_filter(
    bdd()->query('SELECT id_allergie, libelle_allergie FROM ALLERGIE ORDER BY libelle_allergie')->fetchAll(),
    fn($a) => !in_array($a['id_allergie'], $deja)
);

$age = (new DateTime($pa['date_naissance']))->diff(new DateTime())->y;
$num = 'PA-' . sprintf('%04d', $id);
$ro = $modifiable ? '' : ' readonly';

$messages = [
    'brouillon' => 'Volet médical enregistré en brouillon.',
    'valider'   => 'Volet médical validé.',
    'allergie'  => 'Allergies mises à jour.',
];

entete('Volet médical ' . $num, $u, $fil_base . '<a href="volet-medical.php">Volet médical</a> &rsaquo; <strong>' . $num . '</strong>');
?>
<h1>Volet médical &mdash; <?= $num ?></h1>
<p class="sous-titre"><span class="us">US-05</span><span class="us">US-06</span> Profil médecin</p>

<?php if (isset($messages[$_GET['ok'] ?? ''])): ?><div class="succes"><?= $messages[$_GET['ok']] ?></div><?php endif; ?>
<?php if ($erreurs): ?><div class="erreur"><?= implode('<br>', array_map('e', $erreurs)) ?></div><?php endif; ?>

<div class="bandeau-patient">
  <div><span>Patient</span><strong><?= e($pa['nom_usage'] . ' ' . $pa['prenom']) ?></strong></div>
  <div><span>Né(e) le</span><strong><?= e(date_fr($pa['date_naissance'])) ?> (<?= $age ?> ans)</strong></div>
  <div><span>Service</span><strong><?= e($pa['libelle_service']) ?></strong></div>
  <div><span>Hospitalisation prévue</span><strong><?= e(date_fr($pa['date_hospitalisation_prevue'])) ?></strong></div>
  <div><span>Motif</span><strong><?= e($pa['motif']) ?></strong></div>
  <div><span>Volet</span><strong><?php if (($volet['statut_volet'] ?? '') === 'VALIDE'): ?><span class="badge validee">Validé</span><?php elseif ($volet): ?><span class="badge attente">Brouillon</span><?php else: ?><span class="badge attente">À compléter</span><?php endif; ?></strong></div>
</div>

<?php if (!$modifiable): ?><div class="info">Pré-admission annulée : volet en lecture seule.</div><?php endif; ?>

<section class="carte">
  <h2>Volet administratif <span class="badge sensible">Lecture seule</span></h2>
  <div class="grille">
    <div class="champ"><label>Coordonnées du patient</label><input value="<?= e($pa['adresse'] . ', ' . $pa['code_postal'] . ' ' . $pa['ville']) ?>" readonly></div>
    <div class="champ"><label>Saisi par</label><input value="<?= e($pa['createur_prenom'] . ' ' . $pa['createur_nom'] . ' — ' . date_fr($pa['date_creation'])) ?>" readonly></div>
  </div>
</section>

<section class="carte" id="allergies">
  <h2>Allergies <span class="badge sensible">Donnée de santé</span></h2>
  <?php if (!$allergies): ?>
    <p class="note">Aucune allergie connue enregistrée.</p>
  <?php else: ?>
  <table>
    <tr><th>Allergie</th><th>Précision</th><th></th></tr>
    <?php foreach ($allergies as $a): ?>
    <tr>
      <td><?= e($a['libelle_allergie']) ?></td>
      <td><?= e($a['precision_allergie'] ?? '') ?></td>
      <td><?php if ($modifiable): ?>
        <form method="post" style="margin:0">
          <input type="hidden" name="csrf" value="<?= e(jeton_csrf()) ?>">
          <input type="hidden" name="id_allergie" value="<?= (int) $a['id_allergie'] ?>">
          <button type="submit" name="action" value="retirer_allergie" class="btn-danger">Retirer</button>
        </form>
      <?php endif; ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
  <?php if ($modifiable && $referentiel): ?>
  <form method="post" class="filtres" style="margin-top:12px">
    <input type="hidden" name="csrf" value="<?= e(jeton_csrf()) ?>">
    <div class="champ"><label for="id_allergie">Ajouter une allergie</label>
      <select id="id_allergie" name="id_allergie" required>
        <option value="">-- Référentiel allergies --</option>
        <?php foreach ($referentiel as $a): ?><option value="<?= (int) $a['id_allergie'] ?>"><?= e($a['libelle_allergie']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="champ" style="flex:1"><label for="precision">Précision</label>
      <input id="precision" name="precision" maxlength="255" placeholder="Nature et date de la réaction"></div>
    <button type="submit" name="action" value="ajout_allergie" class="btn-secondaire">Ajouter</button>
  </form>
  <?php endif; ?>
  <p class="note">Les allergies sont rattachées au patient : elles le suivent d'une pré-admission à l'autre.</p>
</section>

<form method="post">
  <input type="hidden" name="csrf" value="<?= e(jeton_csrf()) ?>">

  <section class="carte">
    <h2>Antécédents <span class="badge sensible">Donnée de santé</span></h2>
    <div class="champ large">
      <label for="antecedents">Antécédents médicaux et chirurgicaux</label>
      <textarea id="antecedents" name="antecedents" maxlength="<?= TAILLE_MAX_TEXTE ?>"<?= $ro ?>><?= e($valeurs['antecedents']) ?></textarea>
      <?php if (isset($erreurs['antecedents'])): ?><div class="err-champ"><?= e($erreurs['antecedents']) ?></div><?php endif; ?>
    </div>
  </section>

  <section class="carte">
    <h2>Traitements en cours <span class="badge sensible">Donnée de santé</span></h2>
    <div class="champ large">
      <label for="traitements_en_cours">Traitements et posologies</label>
      <textarea id="traitements_en_cours" name="traitements_en_cours" maxlength="<?= TAILLE_MAX_TEXTE ?>"<?= $ro ?>><?= e($valeurs['traitements_en_cours']) ?></textarea>
      <?php if (isset($erreurs['traitements_en_cours'])): ?><div class="err-champ"><?= e($erreurs['traitements_en_cours']) ?></div><?php endif; ?>
    </div>
  </section>

  <section class="carte">
    <h2>Avis pré-opératoire <span class="badge sensible">Donnée de santé</span></h2>
    <div class="champ large">
      <label for="avis_preoperatoire">Avis du praticien <span class="obli">*</span></label>
      <textarea id="avis_preoperatoire" name="avis_preoperatoire" maxlength="<?= TAILLE_MAX_TEXTE ?>"
        placeholder="Conclusion, réserves éventuelles, examens complémentaires demandés"<?= $ro ?>
        <?= isset($erreurs['avis_preoperatoire']) ? 'class="invalide"' : '' ?>><?= e($valeurs['avis_preoperatoire']) ?></textarea>
      <?php if (isset($erreurs['avis_preoperatoire'])): ?><div class="err-champ"><?= e($erreurs['avis_preoperatoire']) ?></div><?php endif; ?>
    </div>
    <div class="grille" style="margin-top:12px">
      <div class="champ"><label for="conclusion">Conclusion <span class="obli">*</span></label>
        <select id="conclusion" name="conclusion"<?= $modifiable ? '' : ' disabled' ?><?= isset($erreurs['conclusion']) ? ' class="invalide"' : '' ?>>
          <option value="">-- À choisir --</option>
          <?php foreach (CONCLUSIONS as $code => $lib): ?>
            <option value="<?= $code ?>"<?= ($valeurs['conclusion'] ?? '') === $code ? ' selected' : '' ?>><?= $lib ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($erreurs['conclusion'])): ?><div class="err-champ"><?= e($erreurs['conclusion']) ?></div><?php endif; ?>
      </div>
      <div class="champ"><label>Auteur / date de saisie</label>
        <input value="<?= $volet ? e('Dr ' . $volet['auteur_nom'] . ' — ' . date_fr($volet['date_saisie'])) : 'Pas encore saisi' ?>" readonly></div>
    </div>
  </section>

  <section class="carte">
    <h2>Prise en charge financière</h2>
    <div class="masque">Section réservée au <strong>département administratif</strong> &mdash; non accessible depuis ce profil.<br>
      (mutuelle, numéro d'adhérent, validation de la prise en charge)</div>
  </section>

  <div class="actions">
    <a class="btn btn-secondaire" href="volet-medical.php">Retour à la liste</a>
    <?php if ($modifiable): ?>
      <button type="submit" name="action" value="brouillon" class="btn-secondaire">Enregistrer en brouillon</button>
      <button type="submit" name="action" value="valider" class="btn-primaire">Valider le volet médical</button>
    <?php endif; ?>
  </div>
</form>
<?php pied();
