# Écrans de test des utilisateurs — AP « Pré-admission LPFH »

Socle de l'incrément 1 (Sprint 3) : connexion par profil + contrôle d'accès
de chaque écran, branchés sur `sql/01_structure_socle.sql` et
`sql/02_jeu_essai_socle.sql`. Identifiants (BDD + mot de passe des comptes de test) : `test/config.local.php`,
non versionné — le créer depuis `config.local.example.php`.

## Lancer

Pré-requis : base `clinique` importée (scripts 01 à 07, dans l'ordre), MariaDB 10.11
sur le port 3307 (voir `CONNEXION-BDD.md`). Réglages dans `config.php`.

Depuis le dossier `clinique`, avec le PHP de WAMP :

    C:\wamp64\bin\php\php8.x.x\php.exe -S localhost:8000 -t test

puis ouvrir <http://localhost:8000>. (Ou copier le dossier `test` dans
`C:\wamp64\www\` et ouvrir <http://localhost/test>.)

## Écrans

| Fichier | Rôle | US |
|---|---|---|
| `index.php` | Connexion. Même message pour tous les refus. | US-01 |
| `choix-profil.php` | Comptes à plusieurs profils (chefs de service = MEDECIN + CHEF_SERVICE). Droits = profil actif seul. | US-01 |
| `accueil.php` | Menu construit selon le profil ; écrans interdits affichés hachurés. | — |
| `nouvelle-preadmission.php` | Création d'une pré-admission : saisie (sexe M/F obligatoire, genre Homme / Femme / Autre facultatif avec précision libre si Autre — script 07), récapitulatif, contrôle des doublons patient (même NIR, ou même nom + prénom + date de naissance), enregistrement en transaction. Service = celui de la secrétaire. Logique dans `inc/preadmission.php`. | US-02, US-03 |
| `apercu.php` | Bascule de compte en mode aperçu sans connexion (dev). | — |
| `preadmissions.php` | Liste réelle. Secrétaire / médecin : leur service ; administratif : toute la clinique ; mutuelle masquée au médecin. | US-04, US-05, US-07 |
| `comptes.php` | Comptes + habilitations, lecture seule. DSI uniquement. | US-10, US-11 |
| `volet-medical.php` | Liste des pré-admissions du service + dossier : antécédents, allergies (référentiel), traitements, avis pré-opératoire et conclusion ; brouillon ou validation. Dossier d'un autre service = 403. Consultations et modifications journalisées. | US-05, US-06 |
| `prise-en-charge.php` | Dossiers de toute la clinique ; contrôle NIR + mutuelle valide à la date d'hospitalisation ; validation (bloquée si couverture incomplète) ou refus motivé ; valideur + date enregistrés, décision non modifiable. | US-07, US-08 |
| `occupation.php` | Taux d'occupation par service sur une période (raccourcis ou dates libres), calculé sur les SÉJOURS ; seuil d'alerte 85 % ; export CSV. Aucun nom de patient. | US-09 |
| `audit.php` | Journal d'audit en lecture seule : filtres date / compte / action / résultat, pagination, export CSV pour le DPO. | US-12 |
| `page.php?p=…` | Écrans pas encore codés (planning du service, application 2) : le 403 est déjà actif. | — |
| `recette.php` | Recette automatique : 64 tests (connexion, matrice d'accès, périmètre des données). **Outil de dev.** | Mission 5 |

## Règles appliquées

- Les droits sont lus dans la vue `V_CONNEXION` : compte désactivé,
  personnel sorti, habilitation suspendue / révoquée / expirée = refus.
- L'utilisateur est **relu en base à chaque clic** : une suspension
  ou une révocation faite par la DSI coupe la session immédiatement (US-11).
- Une seule table de droits dans le code : `inc/droits.php` (PAGES).
  Chaque page appelle `exiger_page('<code>')` → 403 sinon, y compris par URL directe.
- Les résultats attendus de `recette.php` sont écrits à la main à partir
  de la matrice des rôles, pas recopiés de `inc/droits.php`.
- Mots de passe : `password_verify()` (bcrypt), requêtes préparées,
  `session_regenerate_id()` à la connexion, jeton CSRF, sortie échappée.

## Mode aperçu sans connexion (dev)

`APERCU_SANS_CONNEXION = true` dans `config.php` : pas d'écran de connexion,
la session s'ouvre sur `APERCU_COMPTE` (j.martin) et une barre jaune permet
de changer de compte de test. Les droits par profil (403) restent actifs.
**À repasser à `false` pour la recette US-01 (écran de connexion).**

`recette.php` attend le jeu d'essai exact : après avoir créé des
pré-admissions, réimporter `00` → `01` → `02` avant de la lancer.

## Avant la mise en recette / production

- `APERCU_SANS_CONNEXION = false` dans `config.php`.
- `MODE_TEST = false` dans `config.php` (cache les comptes de test et `recette.php`).
- Compte MariaDB `app_lpfh` fourni par le SISR dans `config.local.php`.
- Journal d'audit (`inc/journal.php`) : connexions (succès / échec), accès
  refusés, consultation et modification du volet médical, création de
  pré-admission, décision de prise en charge. Si le script 06 n'est pas
  importé, l'application tourne sans journaliser.
- Compte MariaDB applicatif : retirer UPDATE et DELETE sur `JOURNAL_AUDIT`
  (voir la fin de `sql/06_journal_audit.sql`).
