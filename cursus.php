<?php
// ============================================================
// STAGECONNECT — api/cursus.php
// Gestion du cursus, bulletins, semestres
// ============================================================
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') jsonResp(['ok' => true]);

$action = $_GET['action'] ?? '';

match ($action) {
    'mon_cursus'          => monCursus($pdo),
    'update_infos'        => updateInfosCursus($pdo),
    'upload_bulletin'     => uploadBulletin($pdo),
    'update_semestre'     => updateSemestre($pdo),
    'toggle_visibilite'   => toggleVisibilite($pdo),
    'cursus_candidat'     => cursusCandidatEntreprise($pdo),
    default               => jsonResp(['erreur' => 'Action inconnue'], 400)
};

// ---- Mon cursus complet ----
function monCursus(PDO $pdo): void {
    $uid = requireEtudiant();

    $st = $pdo->prepare("SELECT u.nom, u.prenom, pe.* FROM utilisateurs u JOIN profil_etudiant pe ON pe.utilisateur_id=u.id WHERE u.id=?");
    $st->execute([$uid]);
    $profil = $st->fetch();
    if (!$profil) jsonResp(['erreur' => 'Profil introuvable'], 404);

    $st = $pdo->prepare("SELECT * FROM cursus WHERE etudiant_id=?");
    $st->execute([$uid]);
    $cursus = $st->fetch() ?: [];

    $st = $pdo->prepare("SELECT * FROM semestres WHERE etudiant_id=? ORDER BY cycle, niveau, numero_semestre");
    $st->execute([$uid]);
    $sems = $st->fetchAll();

    foreach ($sems as &$s) {
        $s['bulletin_url'] = $s['bulletin_path'] ? $s['bulletin_path'] : null;
    }

    $st = $pdo->prepare("SELECT AVG(moyenne) AS moy FROM semestres WHERE etudiant_id=? AND moyenne IS NOT NULL AND visible=1");
    $st->execute([$uid]);
    $moy = (float)($st->fetchColumn() ?? 0);

    jsonResp([
        'profil'   => $profil,
        'cursus'   => $cursus,
        'semestres'=> $sems,
        'moy_generale' => $moy ? round($moy, 2) : null,
    ]);
}

// ---- Mettre à jour les infos générales du cursus ----
function updateInfosCursus(PDO $pdo): void {
    $uid = requireEtudiant();
    $d   = json_decode(file_get_contents('php://input'), true) ?? [];

    $champs = [
        'ecole_primaire','annee_primaire','diplome_primaire',
        'college','annee_college','diplome_college',
        'lycee','annee_lycee','serie_bac','mention_bac','annee_obtention_bac',
        'etablissement_licence','filiere_licence','niveau_licence','annee_licence',
        'etablissement_master','filiere_master','niveau_master','annee_master',
        'etablissement_doctorat','sujet_these','annee_doctorat',
        'formations_certifications','competences','langues',
    ];

    $sets   = [];
    $params = [];
    foreach ($champs as $c) {
        if (array_key_exists($c, $d)) {
            $sets[]   = "`$c` = ?";
            $params[] = $d[$c];
        }
    }
    if (!$sets) jsonResp(['erreur' => 'Aucun champ à mettre à jour'], 422);

    // Upload CV si présent
    if (!empty($_FILES['cv']['name'])) {
        $path = uploadFichier($_FILES['cv'], 'cv', ['application/pdf']);
        if ($path) { $sets[] = 'cv_path = ?'; $params[] = $path; }
    }

    $params[] = $uid;
    $st = $pdo->prepare("UPDATE cursus SET " . implode(', ', $sets) . " WHERE etudiant_id=?");
    $st->execute($params);

    // Si la table n'a pas encore de ligne, l'insérer
    if ($st->rowCount() === 0) {
        $pdo->prepare("INSERT IGNORE INTO cursus (etudiant_id) VALUES (?)")->execute([$uid]);
        $pdo->prepare("UPDATE cursus SET " . implode(', ', $sets) . " WHERE etudiant_id=?")->execute($params);
    }

    jsonResp(['success' => true]);
}

// ---- Upload bulletin PDF ----
function uploadBulletin(PDO $pdo): void {
    $uid  = requireEtudiant();
    $sid  = (int)($_POST['semestre_id'] ?? 0);
    if (!$sid) jsonResp(['erreur' => 'semestre_id manquant'], 400);

    // Vérifie appartenance
    $st = $pdo->prepare("SELECT id, bulletin_path FROM semestres WHERE id=? AND etudiant_id=?");
    $st->execute([$sid, $uid]);
    $sem = $st->fetch();
    if (!$sem) jsonResp(['erreur' => 'Semestre introuvable'], 403);

    if (empty($_FILES['bulletin']['name'])) jsonResp(['erreur' => 'Aucun fichier reçu'], 400);

    // Supprimer ancien fichier
    if ($sem['bulletin_path']) {
        $old = __DIR__ . '/..' . str_replace('/stageconnect', '', $sem['bulletin_path']);
        if (file_exists($old)) unlink($old);
    }

    $path = uploadFichier($_FILES['bulletin'], 'bulletins', ['application/pdf','image/jpeg','image/png']);
    if (!$path) jsonResp(['erreur' => 'Fichier invalide (PDF/JPG/PNG, max 5 Mo)'], 422);

    $pdo->prepare("UPDATE semestres SET bulletin_path=?, bulletin_nom=? WHERE id=?")
        ->execute([$path, $_FILES['bulletin']['name'], $sid]);

    jsonResp(['success' => true, 'bulletin_url' => $path]);
}

// ---- Mettre à jour moyenne / mention / visible ----
function updateSemestre(PDO $pdo): void {
    $uid = requireEtudiant();
    $d   = json_decode(file_get_contents('php://input'), true) ?? [];
    $sid = (int)($d['semestre_id'] ?? 0);
    if (!$sid) jsonResp(['erreur' => 'semestre_id manquant'], 400);

    // Appartenance
    $st = $pdo->prepare("SELECT id FROM semestres WHERE id=? AND etudiant_id=?");
    $st->execute([$sid, $uid]);
    if (!$st->fetch()) jsonResp(['erreur' => 'Accès refusé'], 403);

    $sets   = [];
    $params = [];
    if (array_key_exists('moyenne', $d)) {
        $m = $d['moyenne'] === '' || $d['moyenne'] === null ? null : (float)$d['moyenne'];
        if ($m !== null && ($m < 0 || $m > 20)) jsonResp(['erreur' => 'Moyenne invalide'], 422);
        $sets[] = 'moyenne = ?'; $params[] = $m;
    }
    if (array_key_exists('mention', $d))         { $sets[] = 'mention = ?';         $params[] = $d['mention']; }
    if (array_key_exists('annee_academique', $d)) { $sets[] = 'annee_academique = ?'; $params[] = $d['annee_academique']; }
    if (array_key_exists('visible', $d))          { $sets[] = 'visible = ?';          $params[] = (int)$d['visible']; }
    if (!$sets) jsonResp(['erreur' => 'Rien à mettre à jour'], 422);

    $params[] = $sid;
    $pdo->prepare("UPDATE semestres SET " . implode(',', $sets) . " WHERE id=?")->execute($params);
    jsonResp(['success' => true]);
}

// ---- Toggle visibilité globale du cursus ----
function toggleVisibilite(PDO $pdo): void {
    $uid = requireEtudiant();
    $d   = json_decode(file_get_contents('php://input'), true) ?? [];
    $v   = (int)($d['visible'] ?? 1);
    $pdo->prepare("UPDATE profil_etudiant SET cursus_visible=? WHERE utilisateur_id=?")->execute([$v, $uid]);
    jsonResp(['success' => true, 'cursus_visible' => $v]);
}

// ---- Cursus d'un candidat (vue entreprise) ----
function cursusCandidatEntreprise(PDO $pdo): void {
    $eid  = requireEntreprise();
    $etid = (int)($_GET['etudiant_id']    ?? 0);
    $cid  = (int)($_GET['candidature_id'] ?? 0);
    if (!$etid || !$cid) jsonResp(['erreur' => 'Paramètres manquants'], 400);

    // Vérifier que la candidature existe et que cet étudiant a partagé son cursus
    $st = $pdo->prepare("
        SELECT c.cursus_partage, pe.cursus_visible
        FROM candidatures c
        JOIN profil_etudiant pe ON pe.utilisateur_id = c.etudiant_id
        WHERE c.id=? AND c.entreprise_id=? AND c.etudiant_id=?
    ");
    $st->execute([$cid, $eid, $etid]);
    $check = $st->fetch();
    if (!$check) jsonResp(['erreur' => 'Accès refusé'], 403);
    if (!$check['cursus_partage'] || !$check['cursus_visible'])
        jsonResp(['erreur' => 'Cursus non partagé par l\'étudiant'], 403);

    // Infos étudiant
    $st = $pdo->prepare("SELECT u.nom, u.prenom, pe.etablissement, pe.filiere, pe.cycle_actuel, pe.niveau_actuel FROM utilisateurs u JOIN profil_etudiant pe ON pe.utilisateur_id=u.id WHERE u.id=?");
    $st->execute([$etid]);
    $etudiant = $st->fetch();

    // Cursus général
    $st = $pdo->prepare("SELECT * FROM cursus WHERE etudiant_id=?");
    $st->execute([$etid]);
    $cursus = $st->fetch() ?: [];

    // Semestres visibles uniquement
    $st = $pdo->prepare("SELECT * FROM semestres WHERE etudiant_id=? AND visible=1 ORDER BY cycle, niveau, numero_semestre");
    $st->execute([$etid]);
    $sems = $st->fetchAll();
    foreach ($sems as &$s) {
        $s['bulletin_url'] = $s['bulletin_path'] ?: null;
        unset($s['bulletin_path']);
    }

    $st = $pdo->prepare("SELECT AVG(moyenne) AS moy, COUNT(*) AS nb FROM semestres WHERE etudiant_id=? AND moyenne IS NOT NULL AND visible=1");
    $st->execute([$etid]);
    $stats = $st->fetch();

    jsonResp([
        'etudiant'  => $etudiant,
        'cursus'    => $cursus,
        'semestres' => $sems,
        'moy_generale'  => $stats['moy'] ? round((float)$stats['moy'], 2) : null,
        'nb_semestres'  => (int)$stats['nb'],
    ]);
}