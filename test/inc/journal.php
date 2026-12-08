<?php
require_once __DIR__ . '/bdd.php';

const ACTIONS_AUDIT = [
    'CONNEXION'                  => 'Connexion',
    'ACCES_ECRAN'                => 'Accès à un écran',
    'CONSULTATION_VOLET_MEDICAL' => 'Consultation du volet médical',
    'MODIF_VOLET_MEDICAL'        => 'Modification du volet médical',
    'CREATION_PRE_ADMISSION'     => 'Création de pré-admission',
    'VALIDATION_PEC'             => 'Décision de prise en charge',
    'EXPORT_JOURNAL'             => 'Export du journal (DPO)',
];

function journaliser(string $action, string $resultat, array $o = []): void
{
    $id_compte = array_key_exists('id_compte', $o) ? $o['id_compte'] : ($_SESSION['id_compte'] ?? null);
    $identifiant = isset($o['identifiant']) ? mb_substr((string) $o['identifiant'], 0, 50) : null;
    try {
        bdd()->prepare(
            'INSERT INTO JOURNAL_AUDIT (type_action, resultat, identifiant_saisi, adresse_ip,
                                        type_objet, id_objet, id_compte, id_patient)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $action, $resultat, $identifiant, $_SERVER['REMOTE_ADDR'] ?? null,
            $o['type_objet'] ?? null, $o['id_objet'] ?? null, $id_compte, $o['id_patient'] ?? null,
        ]);
    } catch (PDOException $ex) {
        if ($ex->getCode() !== '42S02') {
            throw $ex;
        }
    }
}

function journal_disponible(): bool
{
    try {
        bdd()->query('SELECT 1 FROM JOURNAL_AUDIT LIMIT 1');
        return true;
    } catch (PDOException $ex) {
        return false;
    }
}
