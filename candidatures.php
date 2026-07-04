<?php
// ============================================================
// STAGECONNECT — api/candidatures.php
// Gestion côté entreprise
// ============================================================
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') jsonResp(['ok' => true]);

$action = $_GET['action'] ?? '';

match ($action) {
    'liste'          => listeCandidatures($pdo),
    'changer_statut' => changerStatut($pdo),
    default          => jsonResp(['erreur' => 'Action inconnue'], 400)
};

function listeCandidatures(PDO $pdo): void {
    $eid    = requireEntreprise();
    $statut = $_GET['statut'] ?? '';
    $oid    = (int)($_GET['offre_id'] ?? 0);

    $where  = ['c.entreprise_id = ?'];
    $params = [$eid];
    if ($statut) { $where[] = 'c.statut = ?'; $params[] = $statut; }
    if ($oid)    { $where[] = 'c.offre_id = ?'; $params[] = $oid; }

    $w  = implode(' AND ', $where);
    $st = $pdo->prepare("
        SELECT c.*, u.nom, u.prenom, pe.etablissement, pe.filiere, pe.niveau_actuel, pe.cursus_visible,
               o.titre AS offre_titre
        FROM candidatures c
        JOIN utilisateurs u ON c.etudiant_id=u.id
        JOIN profil_etudiant pe ON pe.utilisateur_id=u.id
        JOIN offres o ON c.offre_id=o.id
        WHERE $w
        ORDER BY c.created_at DESC
    ");
    $st->execute($params);
    $rows = $st->fetchAll();

    foreach ($rows as &$r) {
        $r['date_rel'] = dateRel($r['created_at']);
        if ($r['cursus_visible'] && $r['cursus_partage']) {
            $st2 = $pdo->prepare("SELECT AVG(moyenne) AS moy FROM semestres WHERE etudiant_id=? AND visible=1 AND moyenne IS NOT NULL");
            $st2->execute([$r['etudiant_id']]);
            $r['moy_generale'] = round((float)($st2->fetchColumn() ?? 0), 2) ?: null;
        } else {
            $r['moy_generale'] = null;
        }
    }

    // Marquer en_attente → vue
    $ids = array_column(array_filter($rows, fn($r) => $r['statut'] === 'en_attente'), 'id');
    if ($ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("UPDATE candidatures SET statut='vue' WHERE id IN ($ph)")->execute($ids);
    }

    jsonResp(['candidatures' => $rows]);
}

function changerStatut(PDO $pdo): void {
    $eid = requireEntreprise();
    $d   = json_decode(file_get_contents('php://input'), true) ?? [];
    $cid = (int)($d['candidature_id'] ?? 0);
    $s   = $d['statut'] ?? '';
    if (!$cid || !in_array($s, ['retenue','refusee','vue'])) jsonResp(['erreur' => 'Données invalides'], 422);

    $st = $pdo->prepare("UPDATE candidatures SET statut=? WHERE id=? AND entreprise_id=?");
    $st->execute([$s, $cid, $eid]);
    jsonResp(['success' => true]);
}