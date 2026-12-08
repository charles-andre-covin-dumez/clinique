SET NAMES utf8mb4;

ALTER TABLE PRE_ADMISSION
    ADD COLUMN statut_prise_en_charge ENUM('EN_ATTENTE','VALIDEE','REFUSEE') NOT NULL DEFAULT 'EN_ATTENTE' AFTER statut,
    ADD COLUMN date_validation        DATETIME     NULL AFTER statut_prise_en_charge,
    ADD COLUMN commentaire_validation VARCHAR(255) NULL AFTER date_validation,
    ADD COLUMN id_compte_valideur     INT UNSIGNED NULL AFTER id_compte_createur,
    ADD CONSTRAINT fk_pre_admission_valideur FOREIGN KEY (id_compte_valideur)
        REFERENCES COMPTE (id_compte)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT ck_pre_admission_decision CHECK (
        statut_prise_en_charge = 'EN_ATTENTE'
        OR (id_compte_valideur IS NOT NULL AND date_validation IS NOT NULL)
    ),
    ADD CONSTRAINT ck_pre_admission_refus CHECK (
        statut_prise_en_charge <> 'REFUSEE' OR commentaire_validation IS NOT NULL
    );

CREATE INDEX ix_pre_admission_pec ON PRE_ADMISSION (statut_prise_en_charge);
