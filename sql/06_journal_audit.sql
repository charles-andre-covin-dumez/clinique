SET NAMES utf8mb4;

CREATE TABLE JOURNAL_AUDIT (
    id_journal        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    date_heure        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    type_action       VARCHAR(50)  NOT NULL,
    resultat          ENUM('SUCCES','ECHEC','REFUS') NOT NULL,
    identifiant_saisi VARCHAR(50)  NULL,
    adresse_ip        VARCHAR(45)  NULL,
    type_objet        VARCHAR(30)  NULL,
    id_objet          INT UNSIGNED NULL,
    id_compte         INT UNSIGNED NULL,
    id_patient        INT UNSIGNED NULL,
    CONSTRAINT pk_journal_audit   PRIMARY KEY (id_journal),
    CONSTRAINT fk_journal_compte  FOREIGN KEY (id_compte)
        REFERENCES COMPTE (id_compte)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_journal_patient FOREIGN KEY (id_patient)
        REFERENCES PATIENT (id_patient)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX ix_journal_date    ON JOURNAL_AUDIT (date_heure);
CREATE INDEX ix_journal_compte  ON JOURNAL_AUDIT (id_compte, date_heure);
CREATE INDEX ix_journal_patient ON JOURNAL_AUDIT (id_patient, date_heure);
CREATE INDEX ix_journal_action  ON JOURNAL_AUDIT (type_action, date_heure);

