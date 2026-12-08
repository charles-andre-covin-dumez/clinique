SET NAMES utf8mb4;

ALTER TABLE PATIENT
    ADD COLUMN genre           ENUM('HOMME','FEMME','AUTRE') NULL AFTER sexe,
    ADD COLUMN genre_precision VARCHAR(50) NULL AFTER genre,
    ADD CONSTRAINT ck_patient_genre_precision CHECK (genre_precision IS NULL OR genre = 'AUTRE');
