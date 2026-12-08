SET NAMES utf8mb4;

CREATE TABLE SERVICE (
    id_service       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    libelle_service  VARCHAR(50)  NOT NULL,
    type_service     ENUM('MEDICAL','ADMINISTRATIF','TECHNIQUE','DIRECTION') NOT NULL DEFAULT 'MEDICAL',
    CONSTRAINT pk_service         PRIMARY KEY (id_service),
    CONSTRAINT uq_service_libelle UNIQUE (libelle_service)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE PROFIL (
    id_profil       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    libelle_profil  VARCHAR(50)  NOT NULL,
    description     VARCHAR(255) NULL,
    CONSTRAINT pk_profil         PRIMARY KEY (id_profil),
    CONSTRAINT uq_profil_libelle UNIQUE (libelle_profil)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE MUTUELLE (
    id_mutuelle   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom_mutuelle  VARCHAR(100) NOT NULL,
    CONSTRAINT pk_mutuelle     PRIMARY KEY (id_mutuelle),
    CONSTRAINT uq_mutuelle_nom UNIQUE (nom_mutuelle)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE PERSONNEL (
    id_personnel    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom             VARCHAR(50)  NOT NULL,
    prenom          VARCHAR(50)  NOT NULL,
    email_pro       VARCHAR(100) NULL,
    telephone_pro   VARCHAR(15)  NULL,
    fonction        VARCHAR(100) NULL,
    date_entree     DATE         NOT NULL,
    date_sortie     DATE         NULL,
    id_service      INT UNSIGNED NOT NULL,
    CONSTRAINT pk_personnel         PRIMARY KEY (id_personnel),
    CONSTRAINT uq_personnel_email   UNIQUE (email_pro),
    CONSTRAINT fk_personnel_service FOREIGN KEY (id_service)
        REFERENCES SERVICE (id_service)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT ck_personnel_dates   CHECK (date_sortie IS NULL OR date_sortie >= date_entree)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX ix_personnel_service ON PERSONNEL (id_service);
CREATE INDEX ix_personnel_nom     ON PERSONNEL (nom, prenom);

CREATE TABLE COMPTE (
    id_compte               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    identifiant             VARCHAR(50)  NOT NULL,
    mot_de_passe_hash       VARCHAR(255) NOT NULL,
    date_creation           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actif                   TINYINT(1)   NOT NULL DEFAULT 1,
    date_derniere_connexion DATETIME     NULL,
    id_personnel            INT UNSIGNED NOT NULL,
    CONSTRAINT pk_compte             PRIMARY KEY (id_compte),
    CONSTRAINT uq_compte_identifiant UNIQUE (identifiant),
    CONSTRAINT uq_compte_personnel   UNIQUE (id_personnel),
    CONSTRAINT fk_compte_personnel   FOREIGN KEY (id_personnel)
        REFERENCES PERSONNEL (id_personnel)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT ck_compte_actif       CHECK (actif IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE HABILITATION (
    id_habilitation  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    date_debut       DATE         NOT NULL,
    date_fin         DATE         NULL,
    statut           ENUM('ACTIVE','SUSPENDUE','REVOQUEE') NOT NULL DEFAULT 'ACTIVE',
    date_revocation  DATETIME     NULL,
    motif_revocation VARCHAR(255) NULL,
    id_personnel     INT UNSIGNED NOT NULL,
    id_profil        INT UNSIGNED NOT NULL,
    CONSTRAINT pk_habilitation           PRIMARY KEY (id_habilitation),
    CONSTRAINT fk_habilitation_personnel FOREIGN KEY (id_personnel)
        REFERENCES PERSONNEL (id_personnel)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_habilitation_profil    FOREIGN KEY (id_profil)
        REFERENCES PROFIL (id_profil)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT ck_habilitation_dates     CHECK (date_fin IS NULL OR date_fin >= date_debut),
    CONSTRAINT ck_habilitation_revoc     CHECK (statut <> 'REVOQUEE' OR date_revocation IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX ix_habilitation_personnel ON HABILITATION (id_personnel, statut);
CREATE INDEX ix_habilitation_profil    ON HABILITATION (id_profil);

CREATE TABLE PATIENT (
    id_patient      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom_usage       VARCHAR(50)  NOT NULL,
    nom_naissance   VARCHAR(50)  NOT NULL,
    prenom          VARCHAR(50)  NOT NULL,
    date_naissance  DATE         NOT NULL,
    sexe            CHAR(1)      NOT NULL,
    adresse         VARCHAR(150) NOT NULL,
    code_postal     CHAR(5)      NOT NULL,
    ville           VARCHAR(50)  NOT NULL,
    telephone       VARCHAR(15)  NULL,
    email           VARCHAR(100) NULL,
    num_secu        VARCHAR(15)  NULL,
    CONSTRAINT pk_patient           PRIMARY KEY (id_patient),
    CONSTRAINT uq_patient_num_secu  UNIQUE (num_secu),
    CONSTRAINT ck_patient_sexe      CHECK (sexe IN ('M', 'F')),
    CONSTRAINT ck_patient_naissance CHECK (date_naissance >= '1900-01-01'),
    CONSTRAINT ck_patient_cp        CHECK (code_postal REGEXP '^[0-9]{5}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX ix_patient_nom ON PATIENT (nom_usage, prenom);

CREATE TABLE PATIENT_MUTUELLE (
    id_patient       INT UNSIGNED NOT NULL,
    id_mutuelle      INT UNSIGNED NOT NULL,
    num_adherent     VARCHAR(30)  NOT NULL,
    date_fin_droits  DATE         NULL,
    CONSTRAINT pk_patient_mutuelle          PRIMARY KEY (id_patient, id_mutuelle),
    CONSTRAINT fk_patient_mutuelle_patient  FOREIGN KEY (id_patient)
        REFERENCES PATIENT (id_patient)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_patient_mutuelle_mutuelle FOREIGN KEY (id_mutuelle)
        REFERENCES MUTUELLE (id_mutuelle)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE PRE_ADMISSION (
    id_pre_admission            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    date_creation               DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_hospitalisation_prevue DATE         NOT NULL,
    motif                       VARCHAR(255) NOT NULL,
    statut                      ENUM('EN_ATTENTE','VALIDEE','REFUSEE','ANNULEE') NOT NULL DEFAULT 'EN_ATTENTE',
    id_patient                  INT UNSIGNED NOT NULL,
    id_service                  INT UNSIGNED NOT NULL,
    id_compte_createur          INT UNSIGNED NOT NULL,
    CONSTRAINT pk_pre_admission          PRIMARY KEY (id_pre_admission),
    CONSTRAINT fk_pre_admission_patient  FOREIGN KEY (id_patient)
        REFERENCES PATIENT (id_patient)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pre_admission_service  FOREIGN KEY (id_service)
        REFERENCES SERVICE (id_service)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pre_admission_createur FOREIGN KEY (id_compte_createur)
        REFERENCES COMPTE (id_compte)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX ix_pre_admission_patient ON PRE_ADMISSION (id_patient);
CREATE INDEX ix_pre_admission_service ON PRE_ADMISSION (id_service, statut);
CREATE INDEX ix_pre_admission_date    ON PRE_ADMISSION (date_hospitalisation_prevue);

CREATE VIEW V_CONNEXION AS
SELECT
    c.id_compte,
    c.identifiant,
    c.mot_de_passe_hash,
    p.id_personnel,
    p.nom,
    p.prenom,
    p.id_service,
    pr.id_profil,
    pr.libelle_profil
FROM COMPTE c
JOIN PERSONNEL    p  ON p.id_personnel = c.id_personnel
JOIN HABILITATION h  ON h.id_personnel = p.id_personnel
JOIN PROFIL       pr ON pr.id_profil   = h.id_profil
WHERE c.actif = 1
  AND (p.date_sortie IS NULL OR p.date_sortie > CURDATE())
  AND h.statut = 'ACTIVE'
  AND h.date_debut <= CURDATE()
  AND (h.date_fin IS NULL OR h.date_fin >= CURDATE());

