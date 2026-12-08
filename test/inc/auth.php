<?php
require_once __DIR__ . '/bdd.php';
require_once __DIR__ . '/droits.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/journal.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
session_start();

const HASH_FACTICE = '$2y$12$7TcVb5myUXSn1mSb7cd/gePSDxdjnLP10wHgDERragH891d4VfVxG';

function verifier_identifiants(string $identifiant, string $mdp): array
{
    $req = bdd()->prepare('SELECT * FROM V_CONNEXION WHERE identifiant = ? ORDER BY id_profil');
    $req->execute([$identifiant]);
    $lignes = $req->fetchAll();

    $hash = $lignes[0]['mot_de_passe_hash'] ?? HASH_FACTICE;
    $mdp_ok = password_verify($mdp, $hash);

    return ($lignes && $mdp_ok) ? $lignes : [];
}

function ouvrir_session(array $lignes): void
{
    session_regenerate_id(true);
    $profils = array_column($lignes, 'libelle_profil');
    $_SESSION = [
        'id_compte'    => (int) $lignes[0]['id_compte'],
        'profil_actif' => count($profils) === 1 ? $profils[0] : null,
    ];
    bdd()->prepare('UPDATE COMPTE SET date_derniere_connexion = NOW() WHERE id_compte = ?')
         ->execute([$_SESSION['id_compte']]);
}

function fermer_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function utilisateur(): ?array
{
    if (empty($_SESSION['id_compte']) && apercu_actif()) {
        ouvrir_session_apercu(APERCU_COMPTE);
    }
    if (empty($_SESSION['id_compte'])) {
        return null;
    }
    $req = bdd()->prepare(
        'SELECT v.id_compte, v.identifiant, v.nom, v.prenom, v.id_service,
                s.libelle_service, v.libelle_profil
         FROM V_CONNEXION v JOIN SERVICE s ON s.id_service = v.id_service
         WHERE v.id_compte = ? ORDER BY v.id_profil'
    );
    $req->execute([$_SESSION['id_compte']]);
    $lignes = $req->fetchAll();

    if (!$lignes) {
        fermer_session();
        return null;
    }
    $profils = array_column($lignes, 'libelle_profil');
    if ($_SESSION['profil_actif'] !== null && !in_array($_SESSION['profil_actif'], $profils, true)) {
        $_SESSION['profil_actif'] = null;
    }
    $u = $lignes[0];
    unset($u['libelle_profil']);
    $u['profils'] = $profils;
    $u['profil_actif'] = $_SESSION['profil_actif'];
    return $u;
}

function exiger_connexion(): array
{
    $u = utilisateur();
    if ($u === null) {
        header('Location: index.php?expire=1');
        exit;
    }
    if ($u['profil_actif'] === null) {
        header('Location: choix-profil.php');
        exit;
    }
    return $u;
}

function exiger_page(string $code_page): array
{
    $u = exiger_connexion();
    if (!peut_acceder($u['profil_actif'], $code_page)) {
        journaliser('ACCES_ECRAN', 'REFUS', ['type_objet' => $code_page]);
        http_response_code(403);
        entete('Accès refusé', $u);
        $titre = PAGES[$code_page]['titre'] ?? $code_page;
        echo '<div class="erreur"><strong>Accès refusé (403).</strong> Le profil <strong>'
           . e(LIBELLES_PROFILS[$u['profil_actif']]) . '</strong> ne permet pas d\'ouvrir l\'écran « '
           . e($titre) . ' ».</div>';
        echo '<p><a href="accueil.php">Retour à l\'accueil</a></p>';
        pied();
        exit;
    }
    return $u;
}

function apercu_actif(): bool
{
    return MODE_TEST && APERCU_SANS_CONNEXION;
}

function ouvrir_session_apercu(string $identifiant): bool
{
    $req = bdd()->prepare('SELECT * FROM V_CONNEXION WHERE identifiant = ? ORDER BY id_profil');
    $req->execute([$identifiant]);
    $lignes = $req->fetchAll();
    if (!$lignes) {
        return false;
    }
    ouvrir_session($lignes);
    return true;
}

const APERCU_COMPTES = [
    'j.martin'   => 'Secrétaire (Chirurgie)',
    's.leroy'    => 'Secrétaire (Neurologie)',
    'k.benali'   => 'Médecin',
    'a.covillon' => 'Médecin + chef de service',
    'n.dupont'   => 'Administratif',
    'm.gousse'   => 'DSI',
];

function jeton_csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function verifier_csrf(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}
