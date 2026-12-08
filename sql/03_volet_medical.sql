SET NAMES utf8mb4;

CREATE TABLE ALLERGIE (
    id_allergie       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    libelle_allergie  VARCHAR(100) NOT NULL,
    CONSTRAINT pk_allergie         PRIMARY KEY (id_allergie),
    CONSTRAINT uq_allergie_libelle UNIQUE (libelle_allergie)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE VOLET_MEDICAL (
    id_volet             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    antecedents          TEXT         NULL,
    traitements_en_cours TEXT         NULL,
    avis_preoperatoire   TEXT         NULL,
    conclusion           ENUM('FAVORABLE','FAVORABLE_RESERVE','DEFAVORABLE') NULL,
    statut_volet         ENUM('BROUILLON','VALIDE') NOT NULL DEFAULT 'BROUILLON',
    date_saisie          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_pre_admission     INT UNSIGNED NOT NULL,
    id_compte_auteur     INT UNSIGNED NOT NULL,
    CONSTRAINT pk_volet_medical       PRIMARY KEY (id_volet),
    CONSTRAINT uq_volet_pre_admission UNIQUE (id_pre_admission),
    CONSTRAINT fk_volet_pre_admission FOREIGN KEY (id_pre_admission)
        REFERENCES PRE_ADMISSION (id_pre_admission)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_volet_compte_auteur FOREIGN KEY (id_compte_auteur)
        REFERENCES COMPTE (id_compte)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT ck_volet_valide CHECK (
        statut_volet <> 'VALIDE' OR (avis_preoperatoire IS NOT NULL AND conclusion IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE PATIENT_ALLERGIE (
    id_patient         INT UNSIGNED NOT NULL,
    id_allergie        INT UNSIGNED NOT NULL,
    precision_allergie VARCHAR(255) NULL,
    CONSTRAINT pk_patient_allergie          PRIMARY KEY (id_patient, id_allergie),
    CONSTRAINT fk_patient_allergie_patient  FOREIGN KEY (id_patient)
        REFERENCES PATIENT (id_patient)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_patient_allergie_allergie FOREIGN KEY (id_allergie)
        REFERENCES ALLERGIE (id_allergie)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO ALLERGIE (id_allergie, libelle_allergie) VALUES
    (1, 'Pénicilline'),
    (2, 'Latex'),
    (3, 'Iode (produits de contraste)'),
    (4, 'Aspirine / AINS'),
    (5, 'Arachide'),
    (6, 'Sulfamides'),
    (7, 'Codéine / opiacés'),
    (8, 'Œuf');

INSERT INTO PATIENT_ALLERGIE (id_patient, id_allergie, precision_allergie) VALUES
    (1, 1, 'Urticaire généralisée (2011)'),
    (2, 2, 'Réaction cutanée locale');

INSERT INTO VOLET_MEDICAL (antecedents, traitements_en_cours, avis_preoperatoire, conclusion,
                           statut_volet, id_pre_admission, id_compte_auteur) VALUES
    ('Appendicectomie 1996. HTA traitée depuis 2019.', 'Amlodipine 5 mg, 1 cp le matin.',
     'Patiente apte. Bilan biologique standard récent normal.', 'FAVORABLE', 'VALIDE', 2, 3),
    ('Coxarthrose droite évoluée. Diabète de type 2.', 'Metformine 1000 mg matin et soir.',
     NULL, NULL, 'BROUILLON', 1, 9);
