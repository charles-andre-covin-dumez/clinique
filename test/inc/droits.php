<?php
const LIBELLES_PROFILS = [
    'SECRETAIRE_MEDICALE' => 'Secrétaire médicale',
    'MEDECIN'             => 'Médecin',
    'CHEF_SERVICE'        => 'Chef de service',
    'ADMINISTRATIF'       => 'Département administratif',
    'INFORMATICIEN_ADMIN' => 'Informaticien admin (DSI)',
];

const PAGES = [
    'preadmissions' => [
        'titre'   => 'Pré-admissions',
        'desc'    => 'Liste des dossiers (périmètre selon le profil)',
        'url'     => 'preadmissions.php',
        'profils' => ['SECRETAIRE_MEDICALE', 'MEDECIN', 'ADMINISTRATIF'],
        'etat'    => 'dispo',
    ],
    'nouvelle-preadmission' => [
        'titre'   => 'Nouvelle pré-admission',
        'desc'    => 'Identité, coordonnées, motif, service, mutuelle (US-02, US-03)',
        'url'     => 'nouvelle-preadmission.php',
        'profils' => ['SECRETAIRE_MEDICALE'],
        'etat'    => 'dispo',
    ],
    'volet-medical' => [
        'titre'   => 'Volet médical',
        'desc'    => 'Antécédents, allergies, traitements, avis pré-op (US-05, US-06)',
        'url'     => 'volet-medical.php',
        'profils' => ['MEDECIN'],
        'etat'    => 'dispo',
    ],
    'prise-en-charge' => [
        'titre'   => 'Validation prise en charge',
        'desc'    => 'Vérification assurance / mutuelle (US-07, US-08)',
        'url'     => 'prise-en-charge.php',
        'profils' => ['ADMINISTRATIF'],
        'etat'    => 'dispo',
    ],
    'occupation' => [
        'titre'   => "Taux d'occupation",
        'desc'    => 'Chambres par service sur une période (US-09)',
        'url'     => 'occupation.php',
        'profils' => ['ADMINISTRATIF'],
        'etat'    => 'dispo',
    ],
    'planning-service' => [
        'titre'   => 'Planning du service',
        'desc'    => 'Rendez-vous des médecins du service (application 2)',
        'url'     => 'page.php?p=planning-service',
        'profils' => ['CHEF_SERVICE'],
        'etat'    => 'Sprint 6',
    ],
    'comptes' => [
        'titre'   => 'Comptes et habilitations',
        'desc'    => 'Comptes, profils, statuts (US-10, US-11)',
        'url'     => 'comptes.php',
        'profils' => ['INFORMATICIEN_ADMIN'],
        'etat'    => 'dispo',
    ],
    'audit' => [
        'titre'   => "Journaux d'audit",
        'desc'    => 'Traçabilité des accès aux données sensibles (US-12)',
        'url'     => 'audit.php',
        'profils' => ['INFORMATICIEN_ADMIN'],
        'etat'    => 'dispo',
    ],
];

function peut_acceder(string $profil, string $code_page): bool
{
    return isset(PAGES[$code_page]) && in_array($profil, PAGES[$code_page]['profils'], true);
}
