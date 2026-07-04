<?php
require_once 'db.php';
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'etudiant') {
    header("Location: connexion.php");
    exit;
}

$user_id  = $_SESSION['user_id'];
$user_nom = $_SESSION['user_nom'];
$page     = $_GET['page'] ?? 'offres';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if ($_POST['action'] === 'postuler') {
        $offre_id      = intval($_POST['offre_id']);
        $message       = trim($_POST['message'] ?? '');
        $linkedin      = trim($_POST['linkedin'] ?? '');
        $github        = trim($_POST['github'] ?? '');
        $date_debut    = trim($_POST['date_debut'] ?? '');
        $duree_souhait = trim($_POST['duree_souhait'] ?? '');

        $chk = $pdo->prepare("SELECT id FROM candidatures WHERE etudiant_id=? AND offre_id=?");
        $chk->execute([$user_id, $offre_id]);
        if (!$chk->fetch()) {
            $upload_dir = 'uploads/candidatures/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

            $upload_fichier = function(string $field, string $prefix) use ($upload_dir, $user_id): string {
                if (empty($_FILES[$field]['name']) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) return '';
                if ($_FILES[$field]['size'] > 5 * 1024 * 1024) return '';
                $ext  = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
                $safe = in_array($ext, ['pdf','jpg','jpeg','png']) ? $ext : 'pdf';
                $dest = $upload_dir . $prefix . '_' . $user_id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $safe;
                return move_uploaded_file($_FILES[$field]['tmp_name'], $dest) ? $dest : '';
            };

            $cv_path     = $upload_fichier('cv',     'cv');
            $lm_path     = $upload_fichier('lettre', 'lm');
            $releve_path = $upload_fichier('releve', 'releve');

            $ins = $pdo->prepare("
                INSERT INTO candidatures
                    (etudiant_id, offre_id, message, cv_path, lm_path, releve_path, linkedin, github, date_debut_souhaitee, duree_souhaitee)
                VALUES (?,?,?,?,?,?,?,?,?,?)
            ");
            $ins->execute([$user_id, $offre_id, $message, $cv_path, $lm_path, $releve_path, $linkedin, $github, $date_debut, $duree_souhait]);
        }
        header("Location: etudiant.php?page=candidatures&success=1");
        exit;
    }

    if ($_POST['action'] === 'envoyer_rapport') {
        $titre     = trim($_POST['titre']);
        $contenu   = trim($_POST['contenu']);
        $type_rapp = trim($_POST['type_rapport'] ?? 'rapport');
        $semaine   = intval($_POST['semaine'] ?? 0);
        if ($titre && $contenu) {
            $ins = $pdo->prepare("INSERT INTO rapports (etudiant_id, titre, contenu, type_rapport, semaine) VALUES (?,?,?,?,?)");
            $ins->execute([$user_id, $titre, $contenu, $type_rapp, $semaine]);
        }
        header("Location: etudiant.php?page=rapport&success=1");
        exit;
    }

    if ($_POST['action'] === 'save_cursus') {
        $champs = ['ecole_primaire','annee_primaire','diplome_primaire','college','annee_college','diplome_college','lycee','annee_lycee','serie_bac','mention_bac','annee_obtention_bac','etablissement_licence','filiere_licence','niveau_licence','annee_licence','etablissement_master','filiere_master','niveau_master','annee_master','etablissement_doctorat','sujet_these','annee_doctorat','formations_certifications','competences','langues'];
        $data = [];
        foreach ($champs as $champ) $data[$champ] = trim($_POST[$champ] ?? '');
        $chk = $pdo->prepare("SELECT id FROM cursus WHERE etudiant_id=?");
        $chk->execute([$user_id]);
        if ($chk->fetch()) {
            $set = implode(', ', array_map(fn($k) => "`$k`=?", array_keys($data)));
            $upd = $pdo->prepare("UPDATE cursus SET $set WHERE etudiant_id=?");
            $upd->execute([...array_values($data), $user_id]);
        } else {
            $cols = implode(', ', array_map(fn($k) => "`$k`", array_keys($data)));
            $vals = implode(', ', array_fill(0, count($data), '?'));
            $ins  = $pdo->prepare("INSERT INTO cursus (etudiant_id, $cols) VALUES (?, $vals)");
            $ins->execute([$user_id, ...array_values($data)]);
        }
        header("Location: etudiant.php?page=cursus&saved=1");
        exit;
    }

    if ($_POST['action'] === 'save_notes') {
        $cycle = $_POST['cycle'] ?? '';
        if (in_array($cycle, ['licence','master','doctorat'])) {
            $del = $pdo->prepare("DELETE FROM notes_etudiant WHERE etudiant_id=? AND cycle=?");
            $del->execute([$user_id, $cycle]);
            if (!empty($_POST['ue_intitule'])) {
                $ins = $pdo->prepare("INSERT INTO notes_etudiant (etudiant_id, cycle, semestre, ue_code, ue_intitule, note, credit) VALUES (?,?,?,?,?,?,?)");
                foreach ($_POST['ue_intitule'] as $i => $intitule) {
                    if (trim($intitule) === '') continue;
                    $note_val = isset($_POST['note'][$i]) && is_numeric($_POST['note'][$i]) ? $_POST['note'][$i] : null;
                    $cred_val = isset($_POST['credit'][$i]) && is_numeric($_POST['credit'][$i]) ? intval($_POST['credit'][$i]) : null;
                    $ins->execute([$user_id, $cycle, trim($_POST['semestre'][$i] ?? ''), trim($_POST['ue_code'][$i] ?? ''), trim($intitule), $note_val, $cred_val]);
                }
            }
            try {
                $col_releve = "releve_{$cycle}_path";
                $pdo->prepare("UPDATE cursus SET `$col_releve`=NULL, releve_updated_at=NULL WHERE etudiant_id=?")->execute([$user_id]);
            } catch (PDOException $e) {}
        }
        header("Location: etudiant.php?page=cursus&saved=1&tab=" . $cycle);
        exit;
    }
}

// ─── DONNÉES ──────────────────────────────────────────────────────────────────
$search_offre   = trim($_GET['q']       ?? '');
$filter_secteur = trim($_GET['secteur'] ?? '');
$filter_lieu    = trim($_GET['lieu']    ?? '');
$filter_duree   = trim($_GET['duree']   ?? '');

$sql_offres = "SELECT o.*, u.nom AS entreprise_nom FROM offres o JOIN utilisateurs u ON u.id = o.entreprise_id WHERE o.statut = 'ouvert'";
$params_offres = [];
if ($search_offre)   { $sql_offres .= " AND (o.titre LIKE ? OR o.description LIKE ? OR u.nom LIKE ?)"; $params_offres[] = "%$search_offre%"; $params_offres[] = "%$search_offre%"; $params_offres[] = "%$search_offre%"; }
if ($filter_secteur) { $sql_offres .= " AND o.secteur = ?";  $params_offres[] = $filter_secteur; }
if ($filter_lieu)    { $sql_offres .= " AND o.lieu LIKE ?";  $params_offres[] = "%$filter_lieu%"; }
if ($filter_duree)   { $sql_offres .= " AND o.duree = ?";    $params_offres[] = $filter_duree; }
$sql_offres .= " ORDER BY o.created_at DESC";
$stmt_offres = $pdo->prepare($sql_offres);
$stmt_offres->execute($params_offres);
$offres = $stmt_offres->fetchAll(PDO::FETCH_ASSOC);

$stmt_cand = $pdo->prepare("SELECT c.*, o.titre AS offre_titre, o.lieu, o.duree, u.nom AS entreprise_nom FROM candidatures c JOIN offres o ON o.id = c.offre_id JOIN utilisateurs u ON u.id = o.entreprise_id WHERE c.etudiant_id = ? ORDER BY c.created_at DESC");
$stmt_cand->execute([$user_id]);
$candidatures = $stmt_cand->fetchAll(PDO::FETCH_ASSOC);

$stmt_deja = $pdo->prepare("SELECT offre_id FROM candidatures WHERE etudiant_id=?");
$stmt_deja->execute([$user_id]);
$deja_postule = array_column($stmt_deja->fetchAll(PDO::FETCH_ASSOC), 'offre_id');

$stmt_rapp = $pdo->prepare("SELECT * FROM rapports WHERE etudiant_id=? ORDER BY created_at DESC");
$stmt_rapp->execute([$user_id]);
$rapports = $stmt_rapp->fetchAll(PDO::FETCH_ASSOC);

$stmt_cursus = $pdo->prepare("SELECT * FROM cursus WHERE etudiant_id=?");
$stmt_cursus->execute([$user_id]);
$c = $stmt_cursus->fetch(PDO::FETCH_ASSOC) ?: [];

$stmt_notes = $pdo->prepare("SELECT * FROM notes_etudiant WHERE etudiant_id=? ORDER BY cycle, semestre, id");
$stmt_notes->execute([$user_id]);
$all_notes = $stmt_notes->fetchAll(PDO::FETCH_ASSOC);
$notes_par_cycle = ['licence' => [], 'master' => [], 'doctorat' => []];
foreach ($all_notes as $n) { if (isset($notes_par_cycle[$n['cycle']])) $notes_par_cycle[$n['cycle']][] = $n; }

$offre_sel = null;
if (!empty($_GET['postuler_id'])) {
    $stmt_osel = $pdo->prepare("SELECT o.*, u.nom AS entreprise_nom FROM offres o JOIN utilisateurs u ON u.id=o.entreprise_id WHERE o.id=?");
    $stmt_osel->execute([intval($_GET['postuler_id'])]);
    $offre_sel = $stmt_osel->fetch(PDO::FETCH_ASSOC);
}

$nb_total     = count($candidatures);
$nb_acceptees = count(array_filter($candidatures, fn($c) => $c['statut'] === 'accepte'));
$nb_attente   = count(array_filter($candidatures, fn($c) => $c['statut'] === 'en_attente'));
$nb_refusees  = count(array_filter($candidatures, fn($c) => $c['statut'] === 'refuse'));
$nb_rapports_total = count($rapports);
$active_notes_tab = $_GET['tab'] ?? 'licence';

$derniers_exports = [];
try {
    $stmt_exports = $pdo->prepare("SELECT type_export, cycle, created_at FROM exports_log WHERE etudiant_id = ? ORDER BY created_at DESC LIMIT 20");
    $stmt_exports->execute([$user_id]);
    foreach ($stmt_exports->fetchAll(PDO::FETCH_ASSOC) as $ex) {
        $key = $ex['type_export'] . '_' . ($ex['cycle'] ?? 'all');
        if (!isset($derniers_exports[$key])) $derniers_exports[$key] = $ex['created_at'];
    }
} catch (PDOException $e) {}

function calcMoyenne(array $notes): ?float {
    $pts = 0; $creds = 0;
    foreach ($notes as $n) { if ($n['note'] !== null && $n['credit']) { $pts += $n['note'] * $n['credit']; $creds += $n['credit']; } }
    return $creds > 0 ? round($pts / $creds, 2) : null;
}
function noteClass(?float $n): string {
    if ($n === null) return '';
    if ($n >= 16) return 'excellent';
    if ($n >= 14) return 'bien';
    if ($n >= 10) return 'passable';
    return 'echec';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Espace Étudiant – StageConnect</title>
<style>
*, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
body { font-family:'Segoe UI', sans-serif; background: url('imageetudiant.jpg') no-repeat center center fixed; background-size:cover; color:#111827; }
.navbar { background:#1e6e4f; color:white; padding:0 28px; display:flex; align-items:center; justify-content:space-between; height:58px; position:sticky; top:0; z-index:200; box-shadow:0 2px 8px rgba(0,0,0,0.15); }
.navbar .brand { font-size:20px; font-weight:700; }
.navbar .user-info { display:flex; align-items:center; gap:12px; }
.navbar .user-info span { font-size:14px; opacity:0.9; }
.navbar a.logout { color:white; text-decoration:none; background:rgba(255,255,255,0.15); padding:6px 14px; border-radius:6px; font-size:13px; }
.navbar a.logout:hover { background:rgba(255,255,255,0.25); }
.layout { display:flex; min-height:calc(100vh - 58px); }
.sidebar { width:230px; background:white; border-right:1px solid #e5e7eb; padding:20px 0; flex-shrink:0; position:sticky; top:58px; height:calc(100vh - 58px); overflow-y:auto; }
.sidebar-section-title { font-size:10px; font-weight:700; letter-spacing:1.5px; text-transform:uppercase; color:#9ca3af; padding:8px 20px 4px; }
.sidebar a { display:flex; align-items:center; gap:10px; padding:11px 20px; text-decoration:none; color:#4b5563; font-size:14px; font-weight:500; border-left:3px solid transparent; transition:all 0.15s; }
.sidebar a:hover { background:#f9fafb; color:#1e6e4f; }
.sidebar a.active { background:#f0faf5; color:#1e6e4f; border-left-color:#1e6e4f; font-weight:600; }
.sidebar a .badge-count { margin-left:auto; background:#1e6e4f; color:white; font-size:11px; font-weight:700; padding:1px 7px; border-radius:20px; }
.content { flex:1; padding:28px; max-width:980px; }
.page-header { display:flex; align-items:flex-start; justify-content:space-between; gap:12px; margin-bottom:24px; flex-wrap:wrap; }
.page-header-left h2 { font-size:22px; font-weight:700; margin-bottom:4px; }
.page-header-left p { font-size:14px; color:#6b7280; }
.stat-chips { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:20px; }
.stat-chip { background:white; border:1px solid #e5e7eb; border-radius:10px; padding:10px 16px; display:flex; flex-direction:column; gap:2px; min-width:110px; }
.stat-chip .num { font-size:22px; font-weight:700; line-height:1; }
.stat-chip .lbl { font-size:11px; color:#6b7280; }
.chip-green .num { color:#166534; } .chip-yellow .num { color:#854d0e; } .chip-red .num { color:#991b1b; } .chip-blue .num { color:#1d4ed8; }
.search-bar { background:white; border:1px solid #e5e7eb; border-radius:12px; padding:16px 18px; margin-bottom:16px; }
.search-row { display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; }
.search-row .field { flex:1; min-width:160px; }
.search-row .field label { display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px; }
.search-row input, .search-row select { width:100%; padding:8px 11px; border:1.5px solid #d1d5db; border-radius:7px; font-size:13px; outline:none; background:white; }
.search-row input:focus, .search-row select:focus { border-color:#1e6e4f; }
.result-count { font-size:13px; color:#6b7280; margin-top:10px; }
.card { background:white; border-radius:12px; border:1px solid #e5e7eb; padding:20px 22px; margin-bottom:14px; }
.card h3 { font-size:16px; font-weight:600; margin-bottom:6px; }
.card .meta { font-size:13px; color:#6b7280; margin-bottom:10px; }
.card-tags { display:flex; gap:6px; flex-wrap:wrap; margin-bottom:12px; }
.offre-card { background:white; border-radius:12px; border:1px solid #e5e7eb; padding:20px 22px; margin-bottom:14px; transition:box-shadow 0.2s, border-color 0.2s; }
.offre-card:hover { box-shadow:0 4px 16px rgba(0,0,0,0.07); border-color:#a7f3d0; }
.offre-header { display:flex; justify-content:space-between; align-items:flex-start; gap:12px; }
.offre-header-left h3 { font-size:16px; font-weight:700; margin-bottom:4px; }
.offre-company { font-size:14px; font-weight:600; color:#1e6e4f; margin-bottom:8px; }
.offre-meta { font-size:13px; color:#6b7280; margin-bottom:10px; display:flex; gap:14px; flex-wrap:wrap; }
.offre-desc { font-size:14px; color:#374151; line-height:1.6; margin-bottom:14px; }
.badge { display:inline-flex; align-items:center; gap:4px; padding:3px 10px; border-radius:20px; font-size:12px; font-weight:600; }
.badge-green { background:#dcfce7; color:#166534; } .badge-yellow { background:#fef9c3; color:#854d0e; } .badge-red { background:#fee2e2; color:#991b1b; } .badge-blue { background:#dbeafe; color:#1d4ed8; } .badge-gray { background:#f3f4f6; color:#6b7280; }
.tag { display:inline-block; padding:3px 9px; border-radius:6px; font-size:12px; font-weight:500; }
.tag-green { background:#dcfce7; color:#166534; } .tag-blue { background:#dbeafe; color:#1d4ed8; } .tag-orange { background:#fef3c7; color:#92400e; }
.btn { display:inline-flex; align-items:center; gap:6px; padding:9px 18px; border:none; border-radius:7px; cursor:pointer; font-size:14px; font-weight:600; text-decoration:none; transition:all 0.2s; }
.btn-primary { background:#1e6e4f; color:white; } .btn-primary:hover { background:#155a3e; }
.btn-outline { background:white; color:#1e6e4f; border:1.5px solid #1e6e4f; } .btn-outline:hover { background:#f0faf5; }
.btn-sm { padding:6px 13px; font-size:13px; } .btn-xs { padding:4px 10px; font-size:12px; }
.export-zone { display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
.export-btn-cv { display:inline-flex; align-items:center; gap:7px; padding:8px 16px; border-radius:8px; font-size:13px; font-weight:600; cursor:pointer; background:white; color:#1e6e4f; border:1.5px solid #1e6e4f; }
.export-btn-cv:hover { background:#f0faf5; }
.export-btn-releve { display:inline-flex; align-items:center; gap:7px; padding:8px 16px; border-radius:8px; font-size:13px; font-weight:600; cursor:pointer; background:#1e6e4f; color:white; border:1.5px solid #1e6e4f; }
.export-btn-releve:hover { background:#155a3e; }
.export-last { font-size:10px; color:#9ca3af; margin-top:3px; }
.empty { text-align:center; color:#9ca3af; padding:50px 20px; font-size:15px; }
.empty .empty-icon { font-size:40px; margin-bottom:10px; }
.empty p { margin-top:6px; font-size:13px; color:#d1d5db; }
.alert { border-radius:10px; padding:13px 16px; font-size:14px; margin-bottom:14px; display:flex; align-items:flex-start; gap:10px; }
.alert-success { background:#dcfce7; border:1px solid #a7f3d0; color:#166534; }
.alert-info { background:#dbeafe; border:1px solid #93c5fd; color:#1d4ed8; }
.alert-warning { background:#fef9c3; border:1px solid #fde68a; color:#854d0e; }
.modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.45); backdrop-filter:blur(4px); z-index:500; overflow-y:auto; padding:30px 16px; }
.modal-overlay.open { display:flex; align-items:flex-start; justify-content:center; }
.modal { background:white; border-radius:16px; width:100%; max-width:640px; box-shadow:0 20px 60px rgba(0,0,0,0.2); }
.modal-header { display:flex; justify-content:space-between; align-items:center; padding:18px 22px; border-bottom:1px solid #e5e7eb; position:sticky; top:0; background:white; border-radius:16px 16px 0 0; z-index:10; }
.modal-header h3 { font-size:18px; font-weight:700; }
.modal-close { width:32px; height:32px; border-radius:8px; background:#f3f4f6; border:none; cursor:pointer; font-size:16px; color:#6b7280; display:flex; align-items:center; justify-content:center; }
.modal-close:hover { background:#e5e7eb; }
.modal-body { padding:22px; }
.modal-footer { display:flex; gap:10px; justify-content:flex-end; padding:16px 22px; border-top:1px solid #e5e7eb; position:sticky; bottom:0; background:white; border-radius:0 0 16px 16px; }
.form-section { margin-bottom:20px; }
.form-section-title { font-size:11px; font-weight:700; letter-spacing:1.5px; text-transform:uppercase; color:#1e6e4f; margin-bottom:12px; padding-bottom:6px; border-bottom:2px solid #a7f3d0; }
.grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:13px; }
form label { display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:5px; margin-top:12px; }
form label:first-child { margin-top:0; }
form input, form textarea, form select { width:100%; padding:9px 12px; border:1.5px solid #d1d5db; border-radius:7px; font-size:14px; outline:none; transition:border-color 0.2s; background:white; font-family:inherit; }
form input:focus, form textarea:focus, form select:focus { border-color:#1e6e4f; box-shadow:0 0 0 3px rgba(30,110,79,0.08); }
textarea { min-height:90px; resize:vertical; }
.upload-zone { border:2px dashed #d1d5db; border-radius:8px; padding:16px; text-align:center; cursor:pointer; transition:all 0.2s; background:#fafafa; position:relative; }
.upload-zone:hover { border-color:#1e6e4f; background:#f0faf5; }
.upload-zone input[type="file"] { position:absolute; inset:0; opacity:0; cursor:pointer; width:100%; height:100%; padding:0; border:none; background:transparent; }
.upload-zone .upload-icon { font-size:24px; margin-bottom:5px; }
.upload-zone .upload-text { font-size:13px; color:#374151; font-weight:500; }
.upload-zone .upload-sub { font-size:11px; color:#9ca3af; margin-top:2px; }
.already-applied { display:inline-flex; align-items:center; gap:6px; padding:7px 14px; background:#f0faf5; border:1.5px solid #a7f3d0; border-radius:7px; font-size:13px; font-weight:600; color:#166534; }
.cand-card { background:white; border-radius:12px; border:1px solid #e5e7eb; padding:18px 20px; margin-bottom:12px; display:flex; justify-content:space-between; align-items:flex-start; gap:14px; }
.cand-card.accepted { border-left:4px solid #16a34a; } .cand-card.rejected { border-left:4px solid #dc2626; } .cand-card.pending { border-left:4px solid #d97706; }
.cand-card .cand-info h4 { font-size:15px; font-weight:600; margin-bottom:3px; }
.cand-card .cand-info .cand-company { font-size:13px; color:#1e6e4f; font-weight:500; margin-bottom:5px; }
.cand-card .cand-info .cand-meta { font-size:12px; color:#9ca3af; }
.cand-card .cand-right { text-align:right; flex-shrink:0; }
.cand-card .cand-date { font-size:11px; color:#9ca3af; margin-top:6px; }
.accepted-banner { background:linear-gradient(135deg,#dcfce7,#bbf7d0); border:1.5px solid #4ade80; border-radius:12px; padding:16px 18px; margin-bottom:16px; display:flex; align-items:flex-start; gap:12px; }
.accepted-banner .icon { font-size:28px; }
.accepted-banner h4 { font-size:15px; font-weight:700; color:#166534; margin-bottom:3px; }
.accepted-banner p { font-size:13px; color:#166534; }
.rapport-tabs { display:flex; gap:0; margin-bottom:20px; background:white; border-radius:10px; border:1px solid #e5e7eb; overflow:hidden; }
.rtab { flex:1; padding:11px; text-align:center; font-size:13px; font-weight:600; color:#6b7280; cursor:pointer; border-right:1px solid #e5e7eb; transition:all 0.2s; }
.rtab:last-child { border-right:none; } .rtab.active { background:#f0faf5; color:#1e6e4f; } .rtab:hover:not(.active) { background:#f9fafb; }
.rtab-body { display:none; } .rtab-body.active { display:block; }
.rapport-card { background:white; border-radius:12px; border:1px solid #e5e7eb; padding:18px 20px; margin-bottom:12px; }
.rapport-card .rcard-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; }
.rapport-card h4 { font-size:15px; font-weight:600; }
.rapport-card .rcard-meta { font-size:12px; color:#9ca3af; margin-bottom:10px; }
.rapport-card .rcard-content { font-size:14px; color:#374151; line-height:1.6; white-space:pre-wrap; word-break:break-word; }
.cycle-card { background:white; border-radius:12px; border:1px solid #e5e7eb; margin-bottom:12px; overflow:hidden; }
.cycle-header { display:flex; align-items:center; gap:12px; padding:14px 20px; cursor:pointer; background:#f9fafb; border-bottom:1px solid #e5e7eb; user-select:none; transition:background 0.15s; }
.cycle-header:hover { background:#f0faf5; }
.cycle-icon { font-size:20px; } .cycle-title { font-size:15px; font-weight:700; color:#111827; flex:1; }
.cycle-badge { font-size:12px; font-weight:600; padding:2px 8px; border-radius:20px; background:#dcfce7; color:#166534; }
.cycle-toggle { font-size:16px; color:#9ca3af; transition:transform 0.3s; }
.cycle-toggle.open { transform:rotate(180deg); }
.cycle-body { padding:20px; display:none; } .cycle-body.open { display:block; }
.save-bar { position:sticky; bottom:0; background:white; border-top:1px solid #e5e7eb; padding:14px 22px; display:flex; justify-content:space-between; align-items:center; box-shadow:0 -2px 8px rgba(0,0,0,0.06); }
.save-bar .save-hint { font-size:12px; color:#9ca3af; }
@media(max-width:700px) {
    .grid-2 { grid-template-columns:1fr; }
    .layout { flex-direction:column; }
    .sidebar { width:100%; height:auto; position:static; display:flex; flex-wrap:wrap; padding:8px; gap:4px; }
    .sidebar a { border-left:none; border-radius:7px; padding:8px 12px; flex:1; min-width:110px; justify-content:center; }
    .sidebar a.active { border-left:none; }
    .sidebar-section-title { display:none; }
    .cand-card { flex-direction:column; }
    .export-zone { flex-direction:column; }
}
</style>
</head>
<body>

<nav class="navbar">
    <span class="brand">🎓 StageConnect</span>
    <div class="user-info">
        <span>Bonjour, <?= htmlspecialchars($user_nom) ?></span>
        <a href="logout.php" class="logout">Déconnexion</a>
    </div>
</nav>

<div class="layout">
    <nav class="sidebar">
        <div class="sidebar-section-title">Mon espace</div>
        <a href="?page=offres"       class="<?= $page==='offres'       ?'active':'' ?>">🔍 Offres de stage <?php if (!empty($offres)): ?><span class="badge-count"><?= count($offres) ?></span><?php endif; ?></a>
        <a href="?page=candidatures" class="<?= $page==='candidatures' ?'active':'' ?>">📋 Mes candidatures <?php if ($nb_attente): ?><span class="badge-count"><?= $nb_attente ?></span><?php endif; ?></a>
        <a href="?page=rapport"      class="<?= $page==='rapport'      ?'active':'' ?>">📄 Rapports de stage</a>
        <a href="?page=cursus"       class="<?= $page==='cursus'       ?'active':'' ?>">📚 Mon cursus</a>
    </nav>

    <main class="content">

    <?php if ($page === 'offres'): ?>
        <div class="page-header">
            <div class="page-header-left">
                <h2>🔍 Offres de stage</h2>
                <p>Trouvez le stage qui correspond à votre profil et postulez en quelques clics.</p>
            </div>
        </div>
        <form method="GET" action="">
            <input type="hidden" name="page" value="offres">
            <div class="search-bar">
                <div class="search-row">
                    <div class="field" style="flex:2">
                        <label>Recherche</label>
                        <input type="text" name="q" value="<?= htmlspecialchars($search_offre) ?>" placeholder="Titre, entreprise, mot-clé...">
                    </div>
                    <div class="field">
                        <label>Secteur</label>
                        <select name="secteur">
                            <option value="">Tous les secteurs</option>
                            <option value="Informatique" <?= $filter_secteur==='Informatique'?'selected':'' ?>>Informatique / IT</option>
                            <option value="Finance"      <?= $filter_secteur==='Finance'     ?'selected':'' ?>>Finance / Banque</option>
                            <option value="Telecom"      <?= $filter_secteur==='Telecom'     ?'selected':'' ?>>Télécom</option>
                            <option value="Sante"        <?= $filter_secteur==='Sante'       ?'selected':'' ?>>Santé</option>
                            <option value="Education"    <?= $filter_secteur==='Education'   ?'selected':'' ?>>Éducation</option>
                            <option value="Commerce"     <?= $filter_secteur==='Commerce'    ?'selected':'' ?>>Commerce</option>
                            <option value="Autre"        <?= $filter_secteur==='Autre'       ?'selected':'' ?>>Autre</option>
                        </select>
                    </div>
                    <div class="field">
                        <label>Durée</label>
                        <select name="duree">
                            <option value="">Toutes durées</option>
                            <?php foreach (['1 mois','2 mois','3 mois','4 mois','6 mois','12 mois'] as $d): ?>
                            <option value="<?= $d ?>" <?= $filter_duree===$d?'selected':'' ?>><?= $d ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Lieu</label>
                        <input type="text" name="lieu" value="<?= htmlspecialchars($filter_lieu) ?>" placeholder="ex : Dakar, Thiès...">
                    </div>
                    <div style="display:flex;gap:6px;align-items:flex-end">
                        <button type="submit" class="btn btn-primary btn-sm">🔍 Filtrer</button>
                        <?php if ($search_offre || $filter_secteur || $filter_lieu || $filter_duree): ?>
                        <a href="?page=offres" class="btn btn-outline btn-sm">✕ Reset</a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="result-count"><?= count($offres) ?> offre<?= count($offres)>1?'s':'' ?> trouvée<?= count($offres)>1?'s':'' ?></div>
            </div>
        </form>
        <?php if (empty($offres)): ?>
        <div class="empty"><div class="empty-icon">📭</div><div>Aucune offre ne correspond à vos critères.</div></div>
        <?php endif; ?>
        <?php foreach ($offres as $offre): ?>
        <div class="offre-card">
            <div class="offre-header">
                <div class="offre-header-left">
                    <h3><?= htmlspecialchars($offre['titre']) ?></h3>
                    <div class="offre-company">🏢 <?= htmlspecialchars($offre['entreprise_nom']) ?></div>
                    <div class="offre-meta">
                        <?php if (!empty($offre['lieu'])): ?><span>📍 <?= htmlspecialchars($offre['lieu']) ?></span><?php endif; ?>
                        <?php if (!empty($offre['duree'])): ?><span>⏱ <?= htmlspecialchars($offre['duree']) ?></span><?php endif; ?>
                        <?php if (!empty($offre['secteur'])): ?><span>🏷 <?= htmlspecialchars($offre['secteur']) ?></span><?php endif; ?>
                        <?php if (!empty($offre['remuneration'])): ?><span>💰 <?= htmlspecialchars($offre['remuneration']) ?></span><?php endif; ?>
                        <span>📅 Publiée le <?= date('d/m/Y', strtotime($offre['created_at'])) ?></span>
                    </div>
                    <div class="card-tags">
                        <?php if (!empty($offre['secteur'])): ?><span class="tag tag-blue"><?= htmlspecialchars($offre['secteur']) ?></span><?php endif; ?>
                        <?php if (!empty($offre['duree'])): ?><span class="tag tag-green"><?= htmlspecialchars($offre['duree']) ?></span><?php endif; ?>
                        <?php if (!empty($offre['lieu'])): ?><span class="tag tag-orange"><?= htmlspecialchars($offre['lieu']) ?></span><?php endif; ?>
                    </div>
                </div>
            </div>
            <?php if (!empty($offre['description'])): ?>
            <div class="offre-desc"><?= nl2br(htmlspecialchars(substr($offre['description'],0,300))) ?><?= strlen($offre['description'])>300?'...':'' ?></div>
            <?php endif; ?>
            <?php if (in_array($offre['id'], $deja_postule)): ?>
                <span class="already-applied">✔ Candidature envoyée</span>
            <?php else: ?>
                <button class="btn btn-primary" onclick="openPostulModal(<?= $offre['id'] ?>,'<?= addslashes(htmlspecialchars($offre['titre'])) ?>','<?= addslashes(htmlspecialchars($offre['entreprise_nom'])) ?>','<?= addslashes(htmlspecialchars($offre['lieu'] ?? '')) ?>','<?= addslashes(htmlspecialchars($offre['duree'] ?? '')) ?>')">🚀 Postuler</button>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>

    <?php elseif ($page === 'candidatures'): ?>
        <div class="page-header">
            <div class="page-header-left">
                <h2>📋 Mes candidatures</h2>
                <p>Suivez l'état de toutes vos candidatures en temps réel.</p>
            </div>
        </div>
        <?php if (!empty($_GET['success'])): ?>
        <div class="alert alert-success">✅ <strong>Candidature envoyée avec succès !</strong></div>
        <?php endif; ?>
        <div class="stat-chips">
            <div class="stat-chip chip-blue"><span class="num"><?= $nb_total ?></span><span class="lbl">Total</span></div>
            <div class="stat-chip chip-green"><span class="num"><?= $nb_acceptees ?></span><span class="lbl">Acceptées</span></div>
            <div class="stat-chip chip-yellow"><span class="num"><?= $nb_attente ?></span><span class="lbl">En attente</span></div>
            <div class="stat-chip chip-red"><span class="num"><?= $nb_refusees ?></span><span class="lbl">Refusées</span></div>
        </div>
        <?php if (empty($candidatures)): ?>
        <div class="empty"><div class="empty-icon">📭</div><div>Vous n'avez encore postulé à aucune offre.</div><p><a href="?page=offres" style="color:#1e6e4f;font-weight:600">Voir les offres disponibles →</a></p></div>
        <?php else: ?>
        <?php foreach ($candidatures as $cand):
            $cls       = match($cand['statut']) { 'accepte' => 'accepted', 'refuse' => 'rejected', default => 'pending' };
            $badge_cls = match($cand['statut']) { 'accepte' => 'badge-green', 'refuse' => 'badge-red', default => 'badge-yellow' };
            $badge_lbl = match($cand['statut']) { 'accepte' => '✔ Acceptée', 'refuse' => '✗ Refusée', default => '⏳ En attente' };
        ?>
        <?php if ($cand['statut'] === 'accepte'): ?>
        <div class="accepted-banner"><div class="icon">🎉</div><div><h4>Félicitations ! Votre candidature a été acceptée.</h4><p><?= htmlspecialchars($cand['offre_titre']) ?> — <?= htmlspecialchars($cand['entreprise_nom']) ?></p></div></div>
        <?php endif; ?>
        <div class="cand-card <?= $cls ?>">
            <div class="cand-info">
                <h4><?= htmlspecialchars($cand['offre_titre']) ?></h4>
                <div class="cand-company">🏢 <?= htmlspecialchars($cand['entreprise_nom']) ?></div>
                <div class="cand-meta"><?php if (!empty($cand['lieu'])): ?>📍 <?= htmlspecialchars($cand['lieu']) ?> &nbsp;|&nbsp;<?php endif; ?><?php if (!empty($cand['duree'])): ?>⏱ <?= htmlspecialchars($cand['duree']) ?><?php endif; ?></div>
            </div>
            <div class="cand-right">
                <span class="badge <?= $badge_cls ?>"><?= $badge_lbl ?></span>
                <div class="cand-date">Envoyée le <?= date('d/m/Y', strtotime($cand['created_at'])) ?></div>
                <?php if (!empty($cand['cv_path'])): ?><div style="margin-top:8px"><a href="<?= htmlspecialchars($cand['cv_path']) ?>" target="_blank" class="btn btn-outline btn-xs">📄 Mon CV</a></div><?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>

    <?php elseif ($page === 'rapport'): ?>
        <div class="page-header"><div class="page-header-left"><h2>📄 Rapports de stage</h2><p>Rédigez et soumettez vos rapports, journal de bord et évaluations.</p></div></div>
        <?php if (!empty($_GET['success'])): ?><div class="alert alert-success">✅ <div><strong>Rapport soumis avec succès !</strong></div></div><?php endif; ?>
        <div class="rapport-tabs">
            <div class="rtab active" id="tab-rapport"  onclick="switchRtab('rapport')">📝 Nouveau rapport</div>
            <div class="rtab"        id="tab-journal"  onclick="switchRtab('journal')">📅 Journal de bord</div>
            <div class="rtab"        id="tab-eval"     onclick="switchRtab('eval')">⭐ Évaluation encadreur</div>
            <div class="rtab"        id="tab-archives" onclick="switchRtab('archives')">🗂 Mes rapports (<?= $nb_rapports_total ?>)</div>
        </div>
        <div class="rtab-body active" id="rbody-rapport">
            <div class="card">
                <h3>📝 Soumettre un rapport de stage</h3>
                <div class="meta">Ce rapport sera transmis à votre encadreur administratif.</div>
                <form method="POST">
                    <input type="hidden" name="action" value="envoyer_rapport">
                    <input type="hidden" name="type_rapport" value="rapport">
                    <label>Titre du rapport</label>
                    <input type="text" name="titre" placeholder="ex : Rapport de stage – Mois 1" required>
                    <div class="grid-2" style="margin-top:12px">
                        <div><label>Période couverte</label><input type="text" name="periode" placeholder="ex : 1 Juin – 30 Juin 2025"></div>
                        <div><label>Entreprise concernée</label><input type="text" name="entreprise_stage" placeholder="ex : Sonatel"></div>
                    </div>
                    <label>Contenu du rapport</label>
                    <textarea name="contenu" rows="10" placeholder="Décrivez vos missions, apprentissages..." required></textarea>
                    <div style="display:flex;gap:10px;margin-top:14px">
                        <button type="submit" class="btn btn-primary">📤 Soumettre le rapport</button>
                        <button type="reset"  class="btn btn-outline">Effacer</button>
                    </div>
                </form>
            </div>
        </div>
        <div class="rtab-body" id="rbody-journal">
            <div class="card">
                <h3>📅 Journal de bord hebdomadaire</h3>
                <div class="meta">Enregistrez vos activités semaine par semaine.</div>
                <form method="POST">
                    <input type="hidden" name="action" value="envoyer_rapport">
                    <input type="hidden" name="type_rapport" value="journal">
                    <div class="grid-2">
                        <div><label>Semaine n°</label><input type="number" name="semaine" min="1" max="52" placeholder="ex : 4" required></div>
                        <div><label>Période (dates)</label><input type="text" name="titre" placeholder="ex : 19 – 23 Mai 2025" required></div>
                    </div>
                    <label>Activités réalisées cette semaine</label>
                    <textarea name="contenu" rows="5" placeholder="Décrivez les tâches effectuées..." required></textarea>
                    <div style="display:flex;gap:10px;margin-top:14px"><button type="submit" class="btn btn-primary">💾 Enregistrer la semaine</button></div>
                </form>
            </div>
        </div>
        <div class="rtab-body" id="rbody-eval">
            <div class="card">
                <h3>⭐ Évaluation de votre encadreur de stage</h3>
                <div class="meta">Cette évaluation est faite par votre encadreur en entreprise.</div>
                <?php $cand_acceptee = array_filter($candidatures, fn($c) => $c['statut'] === 'accepte'); ?>
                <?php if (!empty($cand_acceptee)): $stage_en_cours = array_values($cand_acceptee)[0]; ?>
                <div style="background:#f0faf5;border:1px solid #a7f3d0;border-radius:10px;padding:14px 16px;margin-bottom:16px">
                    <div style="font-size:13px;font-weight:600;color:#166534;margin-bottom:2px">Stage en cours</div>
                    <div style="font-size:14px;font-weight:700"><?= htmlspecialchars($stage_en_cours['offre_titre']) ?></div>
                    <div style="font-size:13px;color:#1e6e4f"><?= htmlspecialchars($stage_en_cours['entreprise_nom']) ?></div>
                </div>
                <div style="background:#fef9c3;border:1px solid #fde68a;border-radius:10px;padding:14px 16px;font-size:13px;color:#854d0e">⏳ L'évaluation est <strong>en attente</strong> de votre encadreur.</div>
                <?php else: ?>
                <div class="empty"><div class="empty-icon">⏳</div><div>Aucun stage en cours détecté.</div><p>L'évaluation sera disponible une fois votre candidature acceptée.</p></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="rtab-body" id="rbody-archives">
            <?php if (empty($rapports)): ?>
            <div class="empty"><div class="empty-icon">🗂</div><div>Vous n'avez encore soumis aucun rapport.</div></div>
            <?php else: ?>
                <?php foreach ($rapports as $r): ?>
                <div class="rapport-card">
                    <div class="rcard-header">
                        <h4><?= htmlspecialchars($r['titre']) ?></h4>
                        <div><?php if (($r['type_rapport']??'') === 'journal'): ?><span class="badge badge-blue">Journal S<?= intval($r['semaine']??0) ?></span><?php else: ?><span class="badge badge-green">Rapport</span><?php endif; ?></div>
                    </div>
                    <div class="rcard-meta">📅 Soumis le <?= date('d/m/Y à H:i', strtotime($r['created_at'])) ?></div>
                    <div class="rcard-content"><?= nl2br(htmlspecialchars(substr($r['contenu'],0,300))) ?><?= strlen($r['contenu'])>300?' <a href="#" style="color:#1e6e4f;font-size:13px">Lire la suite</a>':'' ?></div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

    <?php elseif ($page === 'cursus'): ?>
        <div class="page-header"><div class="page-header-left"><h2>📚 Mon Cursus Scolaire</h2><p>Ces informations seront visibles par les entreprises lors de vos candidatures.</p></div></div>
        <?php if (!empty($_GET['saved'])): ?><div class="alert alert-success">✅ <div><strong>Sauvegardé !</strong> Votre profil académique a bien été mis à jour.</div></div><?php endif; ?>
        <div class="alert alert-info" style="margin-bottom:20px">ℹ️ <div>Renseignez tous vos cycles scolaires et vos notes.</div></div>
        <form method="POST">
        <input type="hidden" name="action" value="save_cursus">
        <?php
        $cycles = [
            ['primaire',    '🏫', 'Cycle Primaire',           'ecole_primaire',        ['diplome_primaire' => ['CFEE','Non obtenu','En cours']]],
            ['college',     '🏫', 'Cycle Collège (Moyen)',    'college',               ['diplome_college'  => ['BFEM','Non obtenu','En cours']]],
        ];
        foreach ($cycles as [$id, $ico, $titre_cycle, $champ_check, $selects]):
            $rensigne = !empty($c[$champ_check]);
        ?>
        <div class="cycle-card">
            <div class="cycle-header" onclick="toggleCycle('<?= $id ?>')">
                <span class="cycle-icon"><?= $ico ?></span>
                <span class="cycle-title"><?= $titre_cycle ?></span>
                <?php if ($rensigne): ?><span class="cycle-badge">✔ Renseigné</span><?php endif; ?>
                <span class="cycle-toggle" id="toggle-<?= $id ?>">▼</span>
            </div>
            <div class="cycle-body" id="body-<?= $id ?>">
                <?php if ($id === 'primaire'): ?>
                <div class="grid-2">
                    <div><label>Nom de l'école</label><input type="text" name="ecole_primaire" value="<?= htmlspecialchars($c['ecole_primaire'] ?? '') ?>" placeholder="ex : École Primaire Sacré-Cœur"></div>
                    <div><label>Années fréquentées</label><input type="text" name="annee_primaire" value="<?= htmlspecialchars($c['annee_primaire'] ?? '') ?>" placeholder="ex : 2008 – 2014"></div>
                </div>
                <label>Diplôme obtenu</label>
                <select name="diplome_primaire"><option value="">-- Sélectionner --</option><option value="CFEE" <?= ($c['diplome_primaire']??'')==='CFEE'?'selected':'' ?>>CFEE</option><option value="Non obtenu" <?= ($c['diplome_primaire']??'')==='Non obtenu'?'selected':'' ?>>Non obtenu</option><option value="En cours" <?= ($c['diplome_primaire']??'')==='En cours'?'selected':'' ?>>En cours</option></select>
                <?php elseif ($id === 'college'): ?>
                <div class="grid-2">
                    <div><label>Nom du collège</label><input type="text" name="college" value="<?= htmlspecialchars($c['college'] ?? '') ?>" placeholder="ex : CEM Blaise Diagne"></div>
                    <div><label>Années fréquentées</label><input type="text" name="annee_college" value="<?= htmlspecialchars($c['annee_college'] ?? '') ?>" placeholder="ex : 2014 – 2018"></div>
                </div>
                <label>Diplôme obtenu</label>
                <select name="diplome_college"><option value="">-- Sélectionner --</option><option value="BFEM" <?= ($c['diplome_college']??'')==='BFEM'?'selected':'' ?>>BFEM</option><option value="Non obtenu" <?= ($c['diplome_college']??'')==='Non obtenu'?'selected':'' ?>>Non obtenu</option><option value="En cours" <?= ($c['diplome_college']??'')==='En cours'?'selected':'' ?>>En cours</option></select>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- LYCÉE -->
        <div class="cycle-card">
            <div class="cycle-header" onclick="toggleCycle('lycee')"><span class="cycle-icon">🎒</span><span class="cycle-title">Cycle Lycée (Secondaire)</span><?php if (!empty($c['lycee'])): ?><span class="cycle-badge">✔ Renseigné</span><?php endif; ?><span class="cycle-toggle" id="toggle-lycee">▼</span></div>
            <div class="cycle-body" id="body-lycee">
                <div class="grid-2">
                    <div><label>Nom du lycée</label><input type="text" name="lycee" value="<?= htmlspecialchars($c['lycee'] ?? '') ?>" placeholder="ex : Lycée Lamine Guèye"></div>
                    <div><label>Années fréquentées</label><input type="text" name="annee_lycee" value="<?= htmlspecialchars($c['annee_lycee'] ?? '') ?>" placeholder="ex : 2018 – 2021"></div>
                    <div><label>Série du Baccalauréat</label><select name="serie_bac"><option value="">-- Sélectionner --</option><?php foreach (['S1'=>'S1 – Sciences Maths','S2'=>'S2 – Sciences Physiques','S2A'=>'S2A – Agronomie','L1'=>'L1 – Lettres Philo','L2'=>'L2 – Lettres Langues','G'=>'G – Gestion','T1'=>'T1 – Tech. Industrie','T2'=>'T2 – Tech. Économie','Autre'=>'Autre'] as $val => $lbl): ?><option value="<?= $val ?>" <?= ($c['serie_bac']??'')===$val?'selected':'' ?>><?= $lbl ?></option><?php endforeach; ?></select></div>
                    <div><label>Mention au Bac</label><select name="mention_bac"><option value="">-- Sélectionner --</option><?php foreach (['Passable','Assez Bien','Bien','Très Bien','Non obtenu'] as $m): ?><option value="<?= $m ?>" <?= ($c['mention_bac']??'')===$m?'selected':'' ?>><?= $m ?></option><?php endforeach; ?></select></div>
                </div>
                <label>Année d'obtention du Bac</label><input type="text" name="annee_obtention_bac" value="<?= htmlspecialchars($c['annee_obtention_bac'] ?? '') ?>" placeholder="ex : 2021">
            </div>
        </div>

        <!-- LICENCE -->
        <div class="cycle-card">
            <div class="cycle-header" onclick="toggleCycle('licence')"><span class="cycle-icon">🎓</span><span class="cycle-title">Licence (Bac +3)</span><?php if (!empty($c['etablissement_licence'])): ?><span class="cycle-badge">✔ Renseigné</span><?php endif; ?><span class="cycle-toggle" id="toggle-licence">▼</span></div>
            <div class="cycle-body" id="body-licence">
                <div class="grid-2">
                    <div><label>Établissement</label><input type="text" name="etablissement_licence" value="<?= htmlspecialchars($c['etablissement_licence'] ?? '') ?>" placeholder="ex : UCAD, ESP..."></div>
                    <div><label>Filière / Spécialité</label><input type="text" name="filiere_licence" value="<?= htmlspecialchars($c['filiere_licence'] ?? '') ?>" placeholder="ex : Informatique de Gestion"></div>
                    <div><label>Niveau actuel</label><select name="niveau_licence"><option value="">-- Sélectionner --</option><option value="L1" <?= ($c['niveau_licence']??'')==='L1'?'selected':'' ?>>L1</option><option value="L2" <?= ($c['niveau_licence']??'')==='L2'?'selected':'' ?>>L2</option><option value="L3" <?= ($c['niveau_licence']??'')==='L3'?'selected':'' ?>>L3</option><option value="Obtenue" <?= ($c['niveau_licence']??'')==='Obtenue'?'selected':'' ?>>Licence Obtenue ✔</option></select></div>
                    <div><label>Années</label><input type="text" name="annee_licence" value="<?= htmlspecialchars($c['annee_licence'] ?? '') ?>" placeholder="ex : 2021 – 2024"></div>
                </div>
            </div>
        </div>

        <!-- MASTER -->
        <div class="cycle-card">
            <div class="cycle-header" onclick="toggleCycle('master')"><span class="cycle-icon">🎓</span><span class="cycle-title">Master (Bac +5)</span><?php if (!empty($c['etablissement_master'])): ?><span class="cycle-badge">✔ Renseigné</span><?php endif; ?><span class="cycle-toggle" id="toggle-master">▼</span></div>
            <div class="cycle-body" id="body-master">
                <div class="grid-2">
                    <div><label>Établissement</label><input type="text" name="etablissement_master" value="<?= htmlspecialchars($c['etablissement_master'] ?? '') ?>" placeholder="ex : UCAD, UGB..."></div>
                    <div><label>Filière / Spécialité</label><input type="text" name="filiere_master" value="<?= htmlspecialchars($c['filiere_master'] ?? '') ?>" placeholder="ex : Génie Logiciel"></div>
                    <div><label>Niveau actuel</label><select name="niveau_master"><option value="">-- Sélectionner --</option><option value="M1" <?= ($c['niveau_master']??'')==='M1'?'selected':'' ?>>M1</option><option value="M2" <?= ($c['niveau_master']??'')==='M2'?'selected':'' ?>>M2</option><option value="Obtenu" <?= ($c['niveau_master']??'')==='Obtenu'?'selected':'' ?>>Master Obtenu ✔</option></select></div>
                    <div><label>Années</label><input type="text" name="annee_master" value="<?= htmlspecialchars($c['annee_master'] ?? '') ?>" placeholder="ex : 2024 – 2026"></div>
                </div>
            </div>
        </div>

        <!-- DOCTORAT -->
        <div class="cycle-card">
            <div class="cycle-header" onclick="toggleCycle('doctorat')"><span class="cycle-icon">🏅</span><span class="cycle-title">Doctorat (Bac +8)</span><?php if (!empty($c['etablissement_doctorat'])): ?><span class="cycle-badge">✔ Renseigné</span><?php endif; ?><span class="cycle-toggle" id="toggle-doctorat">▼</span></div>
            <div class="cycle-body" id="body-doctorat">
                <div class="grid-2">
                    <div><label>Établissement</label><input type="text" name="etablissement_doctorat" value="<?= htmlspecialchars($c['etablissement_doctorat'] ?? '') ?>" placeholder="ex : UCAD"></div>
                    <div><label>Années</label><input type="text" name="annee_doctorat" value="<?= htmlspecialchars($c['annee_doctorat'] ?? '') ?>" placeholder="ex : 2026 – 2029"></div>
                </div>
                <label>Sujet de thèse</label><input type="text" name="sujet_these" value="<?= htmlspecialchars($c['sujet_these'] ?? '') ?>" placeholder="ex : Intelligence Artificielle et Éducation">
            </div>
        </div>

        <!-- FORMATIONS -->
        <div class="cycle-card">
            <div class="cycle-header" onclick="toggleCycle('formations')"><span class="cycle-icon">📜</span><span class="cycle-title">Formations & Certifications</span><?php if (!empty($c['formations_certifications'])): ?><span class="cycle-badge">✔ Renseigné</span><?php endif; ?><span class="cycle-toggle" id="toggle-formations">▼</span></div>
            <div class="cycle-body" id="body-formations"><label>Listez vos formations (une par ligne)</label><textarea name="formations_certifications" rows="5" placeholder="ex : Certification AWS Cloud – 2023"><?= htmlspecialchars($c['formations_certifications'] ?? '') ?></textarea></div>
        </div>

        <!-- COMPÉTENCES -->
        <div class="cycle-card">
            <div class="cycle-header" onclick="toggleCycle('competences')"><span class="cycle-icon">💡</span><span class="cycle-title">Compétences Techniques</span><?php if (!empty($c['competences'])): ?><span class="cycle-badge">✔ Renseigné</span><?php endif; ?><span class="cycle-toggle" id="toggle-competences">▼</span></div>
            <div class="cycle-body" id="body-competences"><label>Compétences (séparées par des virgules)</label><textarea name="competences" rows="4" placeholder="ex : PHP, JavaScript, MySQL..."><?= htmlspecialchars($c['competences'] ?? '') ?></textarea></div>
        </div>

        <!-- LANGUES -->
        <div class="cycle-card">
            <div class="cycle-header" onclick="toggleCycle('langues')"><span class="cycle-icon">🌍</span><span class="cycle-title">Langues</span><?php if (!empty($c['langues'])): ?><span class="cycle-badge">✔ Renseigné</span><?php endif; ?><span class="cycle-toggle" id="toggle-langues">▼</span></div>
            <div class="cycle-body" id="body-langues"><label>Langues parlées (une par ligne)</label><textarea name="langues" rows="4" placeholder="ex : Français – Courant"><?= htmlspecialchars($c['langues'] ?? '') ?></textarea></div>
        </div>

        <div class="save-bar">
            <span class="save-hint">💡 Ces informations sont visibles par les entreprises à chaque candidature.</span>
            <button type="submit" class="btn btn-primary">💾 Sauvegarder mon cursus</button>
        </div>
        </form>

        <!-- CV & RELEVÉS -->
        <div style="margin-top:32px">
            <div style="margin-bottom:16px"><h2 style="font-size:20px;font-weight:700">📊 CV & Relevés de notes</h2></div>
            <div class="export-zone">
            <?php
            $stmt_cv = $pdo->prepare("SELECT cv_path, releve_licence_path, releve_master_path, releve_doctorat_path FROM cursus WHERE etudiant_id=?");
            $stmt_cv->execute([$user_id]);
            $cursus_docs = $stmt_cv->fetch(PDO::FETCH_ASSOC) ?: [];
            $cv_existe = !empty($cursus_docs['cv_path']) && file_exists($cursus_docs['cv_path']);
            ?>
            <div style="text-align:center">
                <form method="POST" enctype="multipart/form-data" style="display:inline">
                    <input type="hidden" name="action" value="save_cursus">
                    <?php foreach(['ecole_primaire','annee_primaire','diplome_primaire','college','annee_college','diplome_college','lycee','annee_lycee','serie_bac','mention_bac','annee_obtention_bac','etablissement_licence','filiere_licence','niveau_licence','annee_licence','etablissement_master','filiere_master','niveau_master','annee_master','etablissement_doctorat','sujet_these','annee_doctorat','formations_certifications','competences','langues'] as $hf): ?><input type="hidden" name="<?= $hf ?>" value="<?= htmlspecialchars($c[$hf] ?? '') ?>"><?php endforeach; ?>
                    <label for="cv_cursus_input" style="cursor:pointer">
                        <span class="export-btn-cv"><?= $cv_existe ? '📄 Remplacer mon CV' : '📄 Importer mon CV' ?></span>
                    </label>
                    <input type="file" id="cv_cursus_input" name="cv_cursus" accept=".pdf,.doc,.docx" style="display:none" onchange="this.closest('form').submit()">
                </form>
                <?php if ($cv_existe): ?><div style="margin-top:5px"><a href="<?= htmlspecialchars($cursus_docs['cv_path']) ?>" target="_blank" class="btn btn-outline btn-xs">⬇️ Télécharger mon CV</a></div><?php endif; ?>
            </div>
            </div>
        </div>

    <?php endif; ?>

    </main>
</div>

<!-- ══════════════════════════════════════════
     MODAL POSTULER
══════════════════════════════════════════ -->
<div class="modal-overlay" id="modalPostuler">
    <div class="modal">
        <div class="modal-header">
            <div>
                <h3>🚀 Postuler à cette offre</h3>
                <div id="modal-offre-info" style="font-size:13px;color:#6b7280;margin-top:3px"></div>
            </div>
            <button class="modal-close" onclick="closePostulModal()">✕</button>
        </div>
        <form method="POST" enctype="multipart/form-data" id="formPostuler">
            <input type="hidden" name="action"   value="postuler">
            <input type="hidden" name="offre_id" id="modal-offre-id" value="">
            <div class="modal-body">
                <div class="form-section">
                    <div class="form-section-title">✉️ Message de motivation</div>
                    <textarea name="message" rows="5" placeholder="Présentez-vous brièvement et expliquez votre intérêt pour ce stage..." style="width:100%;margin-top:0"></textarea>
                </div>
                <div class="form-section">
                    <div class="form-section-title">📎 Documents (PDF, JPG, PNG — max 5 Mo)</div>
                    <label>CV <span style="color:#dc2626">*</span></label>
                    <div class="upload-zone" id="zone-cv">
                        <input type="file" name="cv" accept=".pdf,.jpg,.jpeg,.png" required onchange="showFileName(this,'zone-cv','cv')">
                        <div class="upload-icon">📄</div>
                        <div class="upload-text" id="label-cv">Cliquez pour déposer votre CV</div>
                        <div class="upload-sub">PDF, JPG ou PNG — max 5 Mo</div>
                    </div>
                    <label style="margin-top:14px">Lettre de motivation</label>
                    <div class="upload-zone" id="zone-lm">
                        <input type="file" name="lettre" accept=".pdf,.jpg,.jpeg,.png" onchange="showFileName(this,'zone-lm','lm')">
                        <div class="upload-icon">📝</div>
                        <div class="upload-text" id="label-lm">Cliquez pour déposer votre lettre</div>
                        <div class="upload-sub">PDF, JPG ou PNG — max 5 Mo (optionnel)</div>
                    </div>
                    <label style="margin-top:14px">Relevé de notes</label>
                    <div class="upload-zone" id="zone-releve">
                        <input type="file" name="releve" accept=".pdf,.jpg,.jpeg,.png" onchange="showFileName(this,'zone-releve','releve')">
                        <div class="upload-icon">📊</div>
                        <div class="upload-text" id="label-releve">Cliquez pour déposer votre relevé</div>
                        <div class="upload-sub">PDF, JPG ou PNG — max 5 Mo (optionnel)</div>
                    </div>
                </div>
                <div class="form-section">
                    <div class="form-section-title">📋 Informations complémentaires</div>
                    <div class="grid-2">
                        <div><label>Date de début souhaitée</label><input type="date" name="date_debut"></div>
                        <div><label>Durée souhaitée</label><select name="duree_souhait"><option value="">-- Sélectionner --</option><option>1 mois</option><option>2 mois</option><option>3 mois</option><option>4 mois</option><option>6 mois</option><option>12 mois</option></select></div>
                        <div><label>LinkedIn (optionnel)</label><input type="url" name="linkedin" placeholder="https://linkedin.com/in/..."></div>
                        <div><label>GitHub (optionnel)</label><input type="url" name="github" placeholder="https://github.com/..."></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closePostulModal()">Annuler</button>
                <button type="submit" class="btn btn-primary" id="btn-submit-postul">🚀 Envoyer ma candidature</button>
            </div>
        </form>
    </div>
</div>

<script>
function openPostulModal(offreId, titre, entreprise, lieu, duree) {
    document.getElementById('modal-offre-id').value = offreId;
    document.getElementById('modal-offre-info').innerHTML = '<strong>' + titre + '</strong>' + (entreprise ? ' — 🏢 ' + entreprise : '') + (lieu ? ' · 📍 ' + lieu : '') + (duree ? ' · ⏱ ' + duree : '');
    document.getElementById('modalPostuler').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closePostulModal() {
    document.getElementById('modalPostuler').classList.remove('open');
    document.body.style.overflow = '';
    document.getElementById('formPostuler').reset();
    ['cv','lm','releve'].forEach(function(k) {
        var labels = { cv:'Cliquez pour déposer votre CV', lm:'Cliquez pour déposer votre lettre', releve:'Cliquez pour déposer votre relevé' };
        var el = document.getElementById('label-' + k);
        if (el) el.textContent = labels[k];
        var zone = document.getElementById('zone-' + k);
        if (zone) { zone.style.borderColor = ''; zone.style.background = ''; }
    });
}
document.getElementById('modalPostuler').addEventListener('click', function(e) { if (e.target === this) closePostulModal(); });
function showFileName(input, zoneId, key) {
    if (input.files && input.files[0]) {
        if (input.files[0].size > 5 * 1024 * 1024) { alert('⚠️ Le fichier dépasse 5 Mo.'); input.value = ''; return; }
        document.getElementById('label-' + key).textContent = '✅ ' + input.files[0].name;
        var zone = document.getElementById(zoneId);
        zone.style.borderColor = '#1e6e4f';
        zone.style.background  = '#f0faf5';
    }
}
document.getElementById('formPostuler').addEventListener('submit', function() {
    var btn = document.getElementById('btn-submit-postul');
    btn.disabled = true; btn.textContent = '⏳ Envoi en cours...';
});
function switchRtab(tab) {
    document.querySelectorAll('.rtab').forEach(function(t) { t.classList.remove('active'); });
    document.querySelectorAll('.rtab-body').forEach(function(b) { b.classList.remove('active'); });
    document.getElementById('tab-' + tab).classList.add('active');
    document.getElementById('rbody-' + tab).classList.add('active');
}
function toggleCycle(id) {
    var body = document.getElementById('body-' + id);
    var toggle = document.getElementById('toggle-' + id);
    var isOpen = body.classList.contains('open');
    body.classList.toggle('open', !isOpen);
    toggle.classList.toggle('open', !isOpen);
}
<?php if ($offre_sel): ?>
window.addEventListener('DOMContentLoaded', function() {
    openPostulModal(<?= $offre_sel['id'] ?>,'<?= addslashes(htmlspecialchars($offre_sel['titre'])) ?>','<?= addslashes(htmlspecialchars($offre_sel['entreprise_nom'])) ?>','<?= addslashes(htmlspecialchars($offre_sel['lieu'] ?? '')) ?>','<?= addslashes(htmlspecialchars($offre_sel['duree'] ?? '')) ?>');
});
<?php endif; ?>
</script>

</body>
</html>