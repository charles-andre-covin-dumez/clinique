<?php
require __DIR__ . '/../../test/config.local.php';
$comptes = ['h.faure', 'f.marquis', 'a.covillon', 'c.quirion', 'p.lemort', 'm.gousse',
            'j.martin', 's.leroy', 'k.benali', 'n.dupont', 't.petit', 'e.roussel',
            'l.girard', 'c.fontaine'];

echo "SET NAMES utf8mb4;\n\n";
foreach ($comptes as $c) {
    $h = password_hash(MDP_TEST, PASSWORD_BCRYPT, ['cost' => 12]);
    printf("UPDATE COMPTE SET mot_de_passe_hash = '%s' WHERE identifiant = '%s';\n", $h, $c);
}
