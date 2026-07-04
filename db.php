<?php
// Fichier : db.php

$host     = 'localhost';
$dbname   = 'stageconnect';
$user     = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;charset=utf8", $user, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8 COLLATE utf8_general_ci");
    $pdo->exec("USE `$dbname`");

    // ── Table utilisateurs ──────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS utilisateurs (
            id           INT AUTO_INCREMENT PRIMARY KEY,
            nom          VARCHAR(100) NOT NULL,
            email        VARCHAR(150) NOT NULL UNIQUE,
            mot_de_passe VARCHAR(255) NOT NULL,
            role         ENUM('etudiant','entreprise','admin') NOT NULL,
            created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");
    foreach (["prenom" => "VARCHAR(100)", "telephone" => "VARCHAR(30)"] as $col => $t) {
        try { $pdo->exec("ALTER TABLE utilisateurs ADD COLUMN `$col` $t"); } catch (PDOException $e) {}
    }

    // ── Table offres ─────────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS offres (
            id            INT AUTO_INCREMENT PRIMARY KEY,
            entreprise_id INT NOT NULL,
            titre         VARCHAR(200) NOT NULL,
            description   TEXT,
            lieu          VARCHAR(150),
            duree         VARCHAR(50),
            date_debut    DATE,
            statut        ENUM('ouvert','ferme') DEFAULT 'ouvert',
            created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (entreprise_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
        )
    ");
    foreach ([
        "remote"            => "VARCHAR(20) DEFAULT 'Non'",
        "remuneration"      => "VARCHAR(100)",
        "niveau_etudes"     => "VARCHAR(50)",
        "formation_requise" => "VARCHAR(150)",
        "competences"       => "TEXT",
        "langues"           => "VARCHAR(255)",
        "avantages"         => "TEXT",
        "contact_rh"        => "VARCHAR(150)",
        "nb_postes"         => "INT DEFAULT 1",
        "secteur"           => "VARCHAR(100)"
    ] as $col => $t) {
        try { $pdo->exec("ALTER TABLE offres ADD COLUMN `$col` $t"); } catch (PDOException $e) {}
    }

    // ── Table candidatures ───────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS candidatures (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            etudiant_id INT NOT NULL,
            offre_id    INT NOT NULL,
            statut      ENUM('en_attente','accepte','refuse') DEFAULT 'en_attente',
            message     TEXT,
            cv_path     VARCHAR(255) DEFAULT NULL,
            lm_path     VARCHAR(255) DEFAULT NULL,
            releve_path VARCHAR(255) DEFAULT NULL,
            created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (etudiant_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
            FOREIGN KEY (offre_id)    REFERENCES offres(id)       ON DELETE CASCADE
        )
    ");
    foreach ([
        "cv_path"                => "VARCHAR(255) DEFAULT NULL",
        "lm_path"                => "VARCHAR(255) DEFAULT NULL",
        "releve_path"            => "VARCHAR(255) DEFAULT NULL",
        "linkedin"               => "VARCHAR(255)",
        "github"                 => "VARCHAR(255)",
        "date_debut_souhaitee"   => "DATE",
        "duree_souhaitee"        => "VARCHAR(50)",
        "commentaire_entreprise" => "TEXT"
    ] as $col => $t) {
        try { $pdo->exec("ALTER TABLE candidatures ADD COLUMN `$col` $t"); } catch (PDOException $e) {}
    }

    // ── Table messages ───────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS messages (
            id              INT AUTO_INCREMENT PRIMARY KEY,
            expediteur_id   INT NOT NULL,
            destinataire_id INT NOT NULL,
            contenu         TEXT NOT NULL,
            lu              TINYINT(1) DEFAULT 0,
            created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (expediteur_id)   REFERENCES utilisateurs(id) ON DELETE CASCADE,
            FOREIGN KEY (destinataire_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
        )
    ");

    // ── Table cursus ─────────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS cursus (
            id                       INT AUTO_INCREMENT PRIMARY KEY,
            etudiant_id              INT NOT NULL UNIQUE,
            ecole_primaire           VARCHAR(255),
            annee_primaire           VARCHAR(50),
            diplome_primaire         VARCHAR(50),
            college                  VARCHAR(255),
            annee_college            VARCHAR(50),
            diplome_college          VARCHAR(50),
            lycee                    VARCHAR(255),
            annee_lycee              VARCHAR(50),
            serie_bac                VARCHAR(20),
            mention_bac              VARCHAR(20),
            annee_obtention_bac      VARCHAR(10),
            etablissement_licence    VARCHAR(255),
            filiere_licence          VARCHAR(255),
            niveau_licence           VARCHAR(20),
            annee_licence            VARCHAR(50),
            etablissement_master     VARCHAR(255),
            filiere_master           VARCHAR(255),
            niveau_master            VARCHAR(20),
            annee_master             VARCHAR(50),
            etablissement_doctorat   VARCHAR(255),
            sujet_these              VARCHAR(255),
            annee_doctorat           VARCHAR(50),
            formations_certifications TEXT,
            competences              TEXT,
            langues                  TEXT,
            cv_path                  VARCHAR(255) DEFAULT NULL,
            created_at               TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (etudiant_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
        )
    ");
    foreach ([
        "formations_certifications" => "TEXT",
        "langues"                   => "TEXT",
        "cv_path"                   => "VARCHAR(255) DEFAULT NULL",
        "cv_pdf_path"               => "VARCHAR(255) DEFAULT NULL",
        "releve_licence_path"       => "VARCHAR(255) DEFAULT NULL",
        "releve_master_path"        => "VARCHAR(255) DEFAULT NULL",
        "releve_doctorat_path"      => "VARCHAR(255) DEFAULT NULL",
        "cv_pdf_updated_at"         => "TIMESTAMP NULL DEFAULT NULL",
        "releve_updated_at"         => "TIMESTAMP NULL DEFAULT NULL",
    ] as $col => $t) {
        try { $pdo->exec("ALTER TABLE cursus ADD COLUMN `$col` $t"); } catch (PDOException $e) {}
    }

    // ── Table rapports ───────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS rapports (
            id           INT AUTO_INCREMENT PRIMARY KEY,
            etudiant_id  INT NOT NULL,
            titre        VARCHAR(200),
            contenu      TEXT,
            type_rapport VARCHAR(50) DEFAULT 'rapport',
            semaine      INT DEFAULT 0,
            created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (etudiant_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
        )
    ");
    foreach ([
        "type_rapport" => "VARCHAR(50) DEFAULT 'rapport'",
        "semaine"      => "INT DEFAULT 0"
    ] as $col => $t) {
        try { $pdo->exec("ALTER TABLE rapports ADD COLUMN `$col` $t"); } catch (PDOException $e) {}
    }

    // ── Table evaluations ────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS evaluations (
            id               INT AUTO_INCREMENT PRIMARY KEY,
            candidature_id   INT NOT NULL UNIQUE,
            entreprise_id    INT NOT NULL,
            etudiant_id      INT NOT NULL,
            ponctualite      VARCHAR(20)  DEFAULT NULL,
            assiduite        VARCHAR(20)  DEFAULT NULL,
            comportement     VARCHAR(20)  DEFAULT NULL,
            competences_eval VARCHAR(20)  DEFAULT NULL,
            initiative       VARCHAR(20)  DEFAULT NULL,
            note_generale    VARCHAR(20)  DEFAULT NULL,
            commentaire      TEXT,
            recommandation   VARCHAR(30)  DEFAULT NULL,
            created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (candidature_id) REFERENCES candidatures(id) ON DELETE CASCADE,
            FOREIGN KEY (entreprise_id)  REFERENCES utilisateurs(id) ON DELETE CASCADE,
            FOREIGN KEY (etudiant_id)    REFERENCES utilisateurs(id) ON DELETE CASCADE
        )
    ");
    foreach ([
        "competences_eval" => "VARCHAR(20) DEFAULT NULL",
        "ponctualite"      => "VARCHAR(20) DEFAULT NULL",
        "assiduite"        => "VARCHAR(20) DEFAULT NULL",
        "comportement"     => "VARCHAR(20) DEFAULT NULL",
        "initiative"       => "VARCHAR(20) DEFAULT NULL",
        "note_generale"    => "VARCHAR(20) DEFAULT NULL",
        "recommandation"   => "VARCHAR(30) DEFAULT NULL",
        "commentaire"      => "TEXT",
        "updated_at"       => "TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"
    ] as $col => $t) {
        try { $pdo->exec("ALTER TABLE evaluations ADD COLUMN `$col` $t"); } catch (PDOException $e) {}
    }

    // ── Table notes_etudiant ─────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS notes_etudiant (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            etudiant_id INT NOT NULL,
            cycle       ENUM('licence','master','doctorat') NOT NULL,
            semestre    VARCHAR(20)  NOT NULL DEFAULT '',
            ue_code     VARCHAR(30)  NOT NULL DEFAULT '',
            ue_intitule VARCHAR(150) NOT NULL,
            note        DECIMAL(5,2) DEFAULT NULL,
            credit      INT          DEFAULT NULL,
            created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (etudiant_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
        )
    ");

    // ── Table exports_log ─────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS exports_log (
            id           INT AUTO_INCREMENT PRIMARY KEY,
            etudiant_id  INT NOT NULL,
            type_export  ENUM('cv','releve') NOT NULL,
            cycle        ENUM('licence','master','doctorat') DEFAULT NULL,
            fichier      VARCHAR(255) DEFAULT NULL,
            ip_address   VARCHAR(45)  DEFAULT NULL,
            created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (etudiant_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
        )
    ");

    // ── Table logs_admin ──────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS logs_admin (
            id         INT AUTO_INCREMENT PRIMARY KEY,
            admin_id   INT NOT NULL,
            action     VARCHAR(100) NOT NULL,
            detail     TEXT,
            ip         VARCHAR(45),
            created_at DATETIME NOT NULL,
            FOREIGN KEY (admin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
        )
    ");

    // ── Table documents_bibliotheque ──────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS documents_bibliotheque (
            id           INT AUTO_INCREMENT PRIMARY KEY,
            etudiant_id  INT NOT NULL,
            type_doc     ENUM('cv','releve_licence','releve_master','releve_doctorat','autre') NOT NULL,
            nom_fichier  VARCHAR(255) NOT NULL,
            chemin       VARCHAR(255) NOT NULL,
            taille_ko    INT          DEFAULT NULL,
            created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (etudiant_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
        )
    ");

    // ── Création des dossiers uploads ─────────────────────────────
    $upload_dirs = [
        'uploads/',
        'uploads/candidatures/',
        'uploads/documents/'
    ];

    $htaccess_content =
        "Options -Indexes\n" .
        "<FilesMatch \"\.(php|php5|php7|phtml|phar|sh|cgi|pl|py)$\">\n" .
        "  Require all denied\n" .
        "</FilesMatch>\n";

    foreach ($upload_dirs as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($dir . '.htaccess', $htaccess_content);
    }

} catch (PDOException $e) {
    die("Erreur de connexion : " . $e->getMessage());
}