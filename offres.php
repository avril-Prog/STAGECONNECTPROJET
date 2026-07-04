<?php
// ============================================================
// STAGECONNECT — api/offres.php
// ============================================================
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') jsonResp(['ok' => true]);

$action = $_GET['action'] ?? '';

match ($action) {
    'liste'              => listeOffres($pdo),
    'detail'             => detailOffre($pdo),
    'postuler'           => postuler($pdo),
    'toggle_sauvegarde'  => toggleSauvegarde($pdo),
    'mes_candidatures'   => mesCandidatures($pdo),
    'check'              => checkCandidature($pdo),
    'creer'              => creerOffre($pdo),
    default              => jsonResp(['erreur' => 'Action inconnue'], 400)
};

// ---- Liste des offres avec filtres ----
function listeOffres(PDO $pdo): void {
    $q       = trim($_GET['q']       ?? '');
    $duree   = trim($_GET['duree']   ?? '');
    $type    = trim($_GET['type']    ?? '');
    $ville   = trim($_GET['ville']   ?? '');
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $limit   = 10;
    $offset  = ($page - 1) * $limit;

    $where  = ["o.statut = 'ouvert'"];
    $params = [];

    if ($q) {
        $where[]  = "(o.titre LIKE ? OR o.description LIKE ? OR u.nom LIKE ?)";
        $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    }
    if ($ville) { $where[] = "o.lieu LIKE ?"; $params[] = "%$ville%"; }
    if ($duree) { $where[] = "o.duree LIKE ?"; $params[] = "%$duree%"; }
    if ($type)  { $where[] = "o.type_stage = ?"; $params[] = $type; }

    $w = implode(' AND ', $where);

    $total = $pdo->prepare("SELECT COUNT(*) FROM offres o JOIN utilisateurs u ON o.entreprise_id=u.id WHERE $w");
    $total->execute($params);
    $total = (int)$total->fetchColumn();

    $st = $pdo->prepare("
        SELECT o.*, u.nom AS entreprise_nom, pe.ville AS entreprise_ville,
               (SELECT COUNT(*) FROM candidatures c WHERE c.offre_id=o.id) AS nb_cand,
               GROUP_CONCAT(co.tag ORDER BY co.id SEPARATOR '||') AS tags
        FROM offres o
        JOIN utilisateurs u ON o.entreprise_id = u.id
        LEFT JOIN profil_entreprise pe ON pe.utilisateur_id = u.id
        LEFT JOIN competences_offre co ON co.offre_id = o.id
        WHERE $w
        GROUP BY o.id
        ORDER BY o.created_at DESC
        LIMIT $limit OFFSET $offset
    ");
    $st->execute($params);
    $offres = $st->fetchAll();

    foreach ($offres as &$o) {
        $o['tags_array']   = $o['tags'] ? explode('||', $o['tags']) : [];
        $o['date_rel']     = dateRel($o['created_at']);
        $o['jours_restants'] = $o['date_limite'] ? max(0, (int)ceil((strtotime($o['date_limite']) - time()) / 86400)) : null;
        unset($o['tags']);
    }

    jsonResp(['offres' => $offres, 'total' => $total, 'pages' => (int)ceil($total / $limit), 'page' => $page]);
}

// ---- Détail d'une offre ----
function detailOffre(PDO $pdo): void {
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonResp(['erreur' => 'id manquant'], 400);

    $st = $pdo->prepare("
        SELECT o.*, u.nom AS entreprise_nom, pe.secteur, pe.ville AS entreprise_ville, pe.description AS desc_entreprise
        FROM offres o
        JOIN utilisateurs u ON o.entreprise_id=u.id
        LEFT JOIN profil_entreprise pe ON pe.utilisateur_id=u.id
        WHERE o.id=?
    ");
    $st->execute([$id]);
    $offre = $st->fetch();
    if (!$offre) jsonResp(['erreur' => 'Offre introuvable'], 404);

    $st = $pdo->prepare("SELECT tag FROM competences_offre WHERE offre_id=?");
    $st->execute([$id]);
    $offre['tags_array'] = array_column($st->fetchAll(), 'tag');

    jsonResp(['offre' => $offre]);
}

// ---- Postuler ----
function postuler(PDO $pdo): void {
    $uid = requireEtudiant();

    $offre_id = (int)($_POST['offre_id'] ?? 0);
    $message  = trim($_POST['message']   ?? '');
    $dispo    = $_POST['disponibilite']  ?? null;
    $langue   = $_POST['niveau_langue']  ?? '';
    $partage  = (int)($_POST['cursus_partage'] ?? 1);

    if (!$offre_id) jsonResp(['erreur' => 'offre_id manquant'], 400);
    if (strlen($message) < 50) jsonResp(['erreur' => 'Message trop court (50 caractères min)'], 422);

    // Vérifier offre active
    $st = $pdo->prepare("SELECT id, entreprise_id FROM offres WHERE id=? AND statut='ouvert'");
    $st->execute([$offre_id]);
    $offre = $st->fetch();
    if (!$offre) jsonResp(['erreur' => 'Offre non disponible'], 404);

    // Doublon
    $st = $pdo->prepare("SELECT id FROM candidatures WHERE etudiant_id=? AND offre_id=?");
    $st->execute([$uid, $offre_id]);
    if ($st->fetch()) jsonResp(['erreur' => 'Vous avez déjà postulé à cette offre'], 409);

    // Upload CV
    $cv_path = null;
    if (!empty($_FILES['cv']['name'])) {
        $cv_path = uploadFichier($_FILES['cv'], 'cv', ['application/pdf']);
        if (!$cv_path) jsonResp(['erreur' => 'CV invalide (PDF, max 5 Mo)'], 422);
    }

    $st = $pdo->prepare("
        INSERT INTO candidatures (etudiant_id, offre_id, entreprise_id, message, cv_path, cursus_partage, disponibilite, niveau_langue)
        VALUES (?,?,?,?,?,?,?,?)
    ");
    $st->execute([$uid, $offre_id, $offre['entreprise_id'], $message, $cv_path, $partage, $dispo ?: null, $langue]);

    $pdo->prepare("UPDATE offres SET nb_candidatures=nb_candidatures+1 WHERE id=?")->execute([$offre_id]);

    jsonResp(['success' => true, 'candidature_id' => (int)$pdo->lastInsertId()]);
}

// ---- Sauvegarder / retirer ----
function toggleSauvegarde(PDO $pdo): void {
    $uid  = requireEtudiant();
    $d    = json_decode(file_get_contents('php://input'), true) ?? [];
    $oid  = (int)($d['offre_id'] ?? 0);
    if (!$oid) jsonResp(['erreur' => 'offre_id manquant'], 400);

    $st = $pdo->prepare("SELECT id FROM sauvegardes WHERE etudiant_id=? AND offre_id=?");
    $st->execute([$uid, $oid]);
    if ($st->fetch()) {
        $pdo->prepare("DELETE FROM sauvegardes WHERE etudiant_id=? AND offre_id=?")->execute([$uid, $oid]);
        jsonResp(['sauvegarde' => false]);
    } else {
        $pdo->prepare("INSERT INTO sauvegardes (etudiant_id, offre_id) VALUES (?,?)")->execute([$uid, $oid]);
        jsonResp(['sauvegarde' => true]);
    }
}

// ---- Mes candidatures ----
function mesCandidatures(PDO $pdo): void {
    $uid = requireEtudiant();
    $st  = $pdo->prepare("
        SELECT c.*, o.titre, o.duree, o.remuneration, u.nom AS entreprise_nom
        FROM candidatures c
        JOIN offres o ON c.offre_id=o.id
        JOIN utilisateurs u ON c.entreprise_id=u.id
        WHERE c.etudiant_id=?
        ORDER BY c.created_at DESC
    ");
    $st->execute([$uid]);
    $rows = $st->fetchAll();
    foreach ($rows as &$r) $r['date_rel'] = dateRel($r['created_at']);
    jsonResp(['candidatures' => $rows]);
}

// ---- Vérifier si déjà candidaté ----
function checkCandidature(PDO $pdo): void {
    $uid = requireEtudiant();
    $oid = (int)($_GET['offre_id'] ?? 0);
    $st  = $pdo->prepare("SELECT statut FROM candidatures WHERE etudiant_id=? AND offre_id=?");
    $st->execute([$uid, $oid]);
    $r = $st->fetch();
    jsonResp(['postule' => (bool)$r, 'statut' => $r['statut'] ?? null]);
}

// ---- Créer une offre (entreprise) ----
function creerOffre(PDO $pdo): void {
    $eid = requireEntreprise();
    $d   = json_decode(file_get_contents('php://input'), true) ?? [];

    $titre = trim($d['titre'] ?? '');
    if (!$titre) jsonResp(['erreur' => 'Titre obligatoire'], 422);

    $st = $pdo->prepare("
        INSERT INTO offres (entreprise_id, titre, description, competences, lieu, duree, remuneration, type_stage, niveau_requis, date_debut, date_limite)
        VALUES (?,?,?,?,?,?,?,?,?,?,?)
    ");
    $st->execute([
        $eid, $titre,
        $d['description']  ?? '',
        $d['competences']  ?? '',
        $d['lieu']         ?? '',
        $d['duree']        ?? '',
        $d['remuneration'] ?? '',
        $d['type_stage']   ?? 'presentiel',
        $d['niveau_requis']?? '',
        $d['date_debut']   ?: null,
        $d['date_limite']  ?: null,
    ]);
    $oid = (int)$pdo->lastInsertId();

    // Tags
    if (!empty($d['tags']) && is_array($d['tags'])) {
        $st = $pdo->prepare("INSERT INTO competences_offre (offre_id, tag) VALUES (?,?)");
        foreach ($d['tags'] as $tag) {
            $tag = trim($tag);
            if ($tag) $st->execute([$oid, $tag]);
        }
    }

    jsonResp(['success' => true, 'offre_id' => $oid]);
} 