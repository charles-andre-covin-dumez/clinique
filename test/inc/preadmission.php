<?php
require_once __DIR__ . '/bdd.php';
require_once __DIR__ . '/journal.php';

const CHAMPS_PREADMISSION = [
    'nom_usage' => '', 'nom_naissance' => '', 'prenom' => '', 'date_naissance' => '',
    'sexe' => '', 'genre' => '', 'genre_precision' => '', 'num_secu' => '',
    'adresse' => '', 'code_postal' => '', 'ville' => '', 'telephone' => '', 'email' => '',
    'date_hospitalisation_prevue' => '', 'motif' => '',
    'id_mutuelle' => '', 'num_adherent' => '', 'date_fin_droits' => '',
];

const GENRES = ['HOMME' => 'Homme', 'FEMME' => 'Femme', 'AUTRE' => 'Autre'];

function saisie_preadmission(array $post): array
{
    $s = [];
    foreach (CHAMPS_PREADMISSION as $champ => $defaut) {
        $s[$champ] = is_string($post[$champ] ?? null) ? trim($post[$champ]) : $defaut;
    }
    return $s;
}

function date_valide(string $texte): ?DateTimeImmutable
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $texte);
    return ($d && $d->format('Y-m-d') === $texte) ? $d : null;
}

function mutuelles(): array
{
    return bdd()->query('SELECT id_mutuelle, nom_mutuelle FROM MUTUELLE ORDER BY nom_mutuelle')->fetchAll();
}

function valider_preadmission(array $s, ?DateTimeImmutable $aujourdhui = null): array
{
    $aujourdhui ??= new DateTimeImmutable('today');
    $err = [];
    $d = [];

    $re_nom = '/^\p{L}[\p{L} \'\-]*$/u';
    foreach (['nom_usage' => "Nom d'usage", 'nom_naissance' => 'Nom de naissance', 'prenom' => 'Prénom'] as $c => $lib) {
        if ($s[$c] === '') {
            $err[$c] = "$lib obligatoire.";
        } elseif (mb_strlen($s[$c]) > 50) {
            $err[$c] = "$lib : 50 caractères maximum.";
        } elseif (!preg_match($re_nom, $s[$c])) {
            $err[$c] = "$lib : lettres, espaces, tirets et apostrophes uniquement.";
        }
    }
    $d['nom_usage']     = mb_strtoupper($s['nom_usage']);
    $d['nom_naissance'] = mb_strtoupper($s['nom_naissance']);
    $d['prenom']        = mb_convert_case(mb_strtolower($s['prenom']), MB_CASE_TITLE);

    $naissance = date_valide($s['date_naissance']);
    if ($s['date_naissance'] === '') {
        $err['date_naissance'] = 'Date de naissance obligatoire.';
    } elseif (!$naissance) {
        $err['date_naissance'] = 'Date de naissance invalide.';
    } elseif ($naissance >= $aujourdhui) {
        $err['date_naissance'] = 'La date de naissance doit être dans le passé.';
    } elseif ($naissance < new DateTimeImmutable('1900-01-01')) {
        $err['date_naissance'] = 'Date de naissance antérieure à 1900.';
    }
    $d['date_naissance'] = $s['date_naissance'];

    if (!in_array($s['sexe'], ['F', 'M'], true)) {
        $err['sexe'] = 'Sexe obligatoire.';
    }
    $d['sexe'] = $s['sexe'];

    if ($s['genre'] !== '' && !isset(GENRES[$s['genre']])) {
        $err['genre'] = 'Genre inconnu.';
    }
    $d['genre'] = isset(GENRES[$s['genre']]) ? $s['genre'] : null;
    $d['genre_precision'] = null;
    if ($d['genre'] === 'AUTRE' && $s['genre_precision'] !== '') {
        if (mb_strlen($s['genre_precision']) > 50) {
            $err['genre_precision'] = 'Précision limitée à 50 caractères.';
        }
        $d['genre_precision'] = $s['genre_precision'];
    }

    $nir = preg_replace('/\s+/', '', $s['num_secu']);
    if ($nir !== '') {
        if (!preg_match('/^\d{15}$/', $nir)) {
            $err['num_secu'] = 'Le numéro de sécurité sociale comporte 15 chiffres.';
        } elseif (in_array($d['sexe'], ['F', 'M'], true) && in_array($nir[0], ['1', '2'], true)
                  && $nir[0] !== ($d['sexe'] === 'M' ? '1' : '2')) {
            $err['num_secu'] = 'Le NIR commence par 1 pour un homme, 2 pour une femme.';
        }
    }
    $d['num_secu'] = $nir === '' ? null : $nir;

    if ($s['adresse'] === '') {
        $err['adresse'] = 'Adresse obligatoire.';
    } elseif (mb_strlen($s['adresse']) > 150) {
        $err['adresse'] = 'Adresse : 150 caractères maximum.';
    }
    $d['adresse'] = $s['adresse'];

    if (!preg_match('/^\d{5}$/', $s['code_postal'])) {
        $err['code_postal'] = 'Code postal : 5 chiffres.';
    }
    $d['code_postal'] = $s['code_postal'];

    if ($s['ville'] === '') {
        $err['ville'] = 'Ville obligatoire.';
    } elseif (mb_strlen($s['ville']) > 50) {
        $err['ville'] = 'Ville : 50 caractères maximum.';
    }
    $d['ville'] = $s['ville'];

    $tel = preg_replace('/[\s.\-]+/', '', $s['telephone']);
    if ($tel !== '' && !preg_match('/^(0\d{9}|\+33\d{9})$/', $tel)) {
        $err['telephone'] = 'Téléphone invalide (ex. 06 12 34 56 78).';
    }
    $d['telephone'] = $tel === '' ? null : $tel;

    if ($s['email'] !== '' && (!filter_var($s['email'], FILTER_VALIDATE_EMAIL) || strlen($s['email']) > 100)) {
        $err['email'] = 'Adresse e-mail invalide.';
    }
    $d['email'] = $s['email'] === '' ? null : mb_strtolower($s['email']);

    $hospi = date_valide($s['date_hospitalisation_prevue']);
    if ($s['date_hospitalisation_prevue'] === '') {
        $err['date_hospitalisation_prevue'] = "Date d'hospitalisation obligatoire.";
    } elseif (!$hospi) {
        $err['date_hospitalisation_prevue'] = "Date d'hospitalisation invalide.";
    } elseif ($hospi <= $aujourdhui) {
        $err['date_hospitalisation_prevue'] = "La date d'hospitalisation doit être postérieure à aujourd'hui.";
    }
    $d['date_hospitalisation_prevue'] = $s['date_hospitalisation_prevue'];

    if ($s['motif'] === '') {
        $err['motif'] = "Motif d'hospitalisation obligatoire.";
    } elseif (mb_strlen($s['motif']) > 255) {
        $err['motif'] = 'Motif : 255 caractères maximum.';
    }
    $d['motif'] = $s['motif'];

    $d['id_mutuelle'] = null;
    $d['num_adherent'] = null;
    $d['date_fin_droits'] = null;
    if ($s['id_mutuelle'] !== '') {
        $ids = array_map('strval', array_column(mutuelles(), 'id_mutuelle'));
        if (!in_array($s['id_mutuelle'], $ids, true)) {
            $err['id_mutuelle'] = 'Mutuelle inconnue.';
        }
        if ($s['num_adherent'] === '') {
            $err['num_adherent'] = "N° d'adhérent obligatoire quand une mutuelle est choisie.";
        } elseif (mb_strlen($s['num_adherent']) > 30) {
            $err['num_adherent'] = "N° d'adhérent : 30 caractères maximum.";
        }
        if ($s['date_fin_droits'] !== '' && !date_valide($s['date_fin_droits'])) {
            $err['date_fin_droits'] = 'Date de fin des droits invalide.';
        }
        $d['id_mutuelle'] = (int) $s['id_mutuelle'];
        $d['num_adherent'] = $s['num_adherent'];
        $d['date_fin_droits'] = $s['date_fin_droits'] === '' ? null : $s['date_fin_droits'];
    }

    return [$d, $err];
}

function patients_similaires(array $d): array
{
    $req = bdd()->prepare(
        'SELECT id_patient, nom_usage, prenom, date_naissance, ville, num_secu,
                (num_secu IS NOT NULL AND num_secu = ?) AS meme_nir
         FROM PATIENT
         WHERE (num_secu IS NOT NULL AND num_secu = ?)
            OR (nom_usage = ? AND prenom = ? AND date_naissance = ?)
         ORDER BY meme_nir DESC, id_patient'
    );
    $req->execute([$d['num_secu'], $d['num_secu'], $d['nom_usage'], $d['prenom'], $d['date_naissance']]);
    return $req->fetchAll();
}

function creer_preadmission(array $d, int $id_service, int $id_compte, ?int $id_patient_existant = null): int
{
    $pdo = bdd();
    $pdo->beginTransaction();
    try {
        if ($id_patient_existant === null) {
            $pdo->prepare(
                'INSERT INTO PATIENT (nom_usage, nom_naissance, prenom, date_naissance, sexe, genre, genre_precision,
                                      adresse, code_postal, ville, telephone, email, num_secu)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $d['nom_usage'], $d['nom_naissance'], $d['prenom'], $d['date_naissance'], $d['sexe'],
                $d['genre'], $d['genre_precision'],
                $d['adresse'], $d['code_postal'], $d['ville'], $d['telephone'], $d['email'], $d['num_secu'],
            ]);
            $id_patient = (int) $pdo->lastInsertId();
        } else {
            $id_patient = $id_patient_existant;
        }

        if ($d['id_mutuelle'] !== null) {
            $pdo->prepare(
                'INSERT INTO PATIENT_MUTUELLE (id_patient, id_mutuelle, num_adherent, date_fin_droits)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE num_adherent = VALUES(num_adherent),
                                         date_fin_droits = VALUES(date_fin_droits)'
            )->execute([$id_patient, $d['id_mutuelle'], $d['num_adherent'], $d['date_fin_droits']]);
        }

        $pdo->prepare(
            "INSERT INTO PRE_ADMISSION (date_hospitalisation_prevue, motif, statut,
                                        id_patient, id_service, id_compte_createur)
             VALUES (?, ?, 'EN_ATTENTE', ?, ?, ?)"
        )->execute([$d['date_hospitalisation_prevue'], $d['motif'], $id_patient, $id_service, $id_compte]);
        $id = (int) $pdo->lastInsertId();

        journaliser('CREATION_PRE_ADMISSION', 'SUCCES', [
            'type_objet' => 'PRE_ADMISSION', 'id_objet' => $id, 'id_patient' => $id_patient, 'id_compte' => $id_compte,
        ]);
        $pdo->commit();
        return $id;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}
