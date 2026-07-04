<?php
// Fichier : admin.php
require_once 'db.php';
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: connexion.php");
    exit;
}

// ─── SÉCURITÉ : Déconnexion automatique après 30 min d'inactivité ─────────────
$inactif_limite = 1800; // 30 minutes
if (isset($_SESSION['derniere_activite']) && (time() - $_SESSION['derniere_activite']) > $inactif_limite) {
    session_unset();
    session_destroy();
    header("Location: connexion.php?raison=inactivite");
    exit;
}
$_SESSION['derniere_activite'] = time();

// ─── SÉCURITÉ : Régénération de session pour éviter la fixation de session ────
if (!isset($_SESSION['session_initiee'])) {
    session_regenerate_id(true);
    $_SESSION['session_initiee'] = true;
}

// ─── SÉCURITÉ : Génération du token CSRF ──────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user_nom = $_SESSION['user_nom'];
$page     = $_GET['page'] ?? 'tableau_de_bord';

// ─── SÉCURITÉ : Fonction de log des actions admin ─────────────────────────────
function log_action_admin(PDO $pdo, int $admin_id, string $action, string $detail = ''): void {
    try {
        $pdo->prepare("
            INSERT INTO logs_admin (admin_id, action, detail, ip, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ")->execute([$admin_id, $action, $detail, $_SERVER['REMOTE_ADDR'] ?? 'inconnue']);
    } catch (Exception $e) {
        // La table logs_admin n'existe peut-être pas encore — on continue sans bloquer
    }
}

// ─── ACTIONS POST ─────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    // ── SÉCURITÉ : Vérification du token CSRF sur toutes les actions POST ──
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        http_response_code(403);
        die("Action non autorisée (token invalide).");
    }

    if ($_POST['action'] === 'supprimer_utilisateur') {
        $uid = intval($_POST['user_id']);

        // ── SÉCURITÉ 1 : L'admin ne peut pas se supprimer lui-même ──
        if ($uid === intval($_SESSION['user_id'])) {
            header("Location: admin.php?page=utilisateurs&erreur=self_delete");
            exit;
        }

        // ── SÉCURITÉ 2 : Vérifier qu'il restera au moins 1 admin après suppression ──
        $cible = $pdo->prepare("SELECT role FROM utilisateurs WHERE id=?");
        $cible->execute([$uid]);
        $cible_role = $cible->fetchColumn();

        if ($cible_role === 'admin') {
            $nb_admins_restants = (int)$pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE role='admin'")->fetchColumn();
            if ($nb_admins_restants <= 1) {
                header("Location: admin.php?page=utilisateurs&erreur=dernier_admin");
                exit;
            }
        }

        // Récupérer le nom avant suppression pour le log
        $stmt_nom = $pdo->prepare("SELECT nom, email FROM utilisateurs WHERE id=?");
        $stmt_nom->execute([$uid]);
        $cible_info = $stmt_nom->fetch(PDO::FETCH_ASSOC);

        $pdo->prepare("DELETE FROM utilisateurs WHERE id=?")->execute([$uid]);

        // ── Log de l'action ──
        log_action_admin($pdo, $_SESSION['user_id'], 'supprimer_utilisateur',
            "Suppression de : {$cible_info['nom']} ({$cible_info['email']})");

        header("Location: admin.php?page=utilisateurs&succes=supprime");
        exit;
    }

    if ($_POST['action'] === 'changer_role') {
        $uid  = intval($_POST['user_id']);
        $role = $_POST['role'];

        if (in_array($role, ['etudiant','entreprise','admin'])) {

            // ── SÉCURITÉ 3 : L'admin ne peut pas changer son propre rôle ──
            if ($uid === intval($_SESSION['user_id'])) {
                header("Location: admin.php?page=utilisateurs&erreur=self_role");
                exit;
            }

            // ── SÉCURITÉ 4 : Empêcher de rétrograder le dernier admin ──
            $stmt_role_actuel = $pdo->prepare("SELECT role FROM utilisateurs WHERE id=?");
            $stmt_role_actuel->execute([$uid]);
            $role_actuel = $stmt_role_actuel->fetchColumn();

            if ($role_actuel === 'admin' && $role !== 'admin') {
                $nb_admins = (int)$pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE role='admin'")->fetchColumn();
                if ($nb_admins <= 1) {
                    header("Location: admin.php?page=utilisateurs&erreur=dernier_admin");
                    exit;
                }
            }

            $pdo->prepare("UPDATE utilisateurs SET role=? WHERE id=?")->execute([$role, $uid]);

            // ── Log de l'action ──
            $stmt_nom2 = $pdo->prepare("SELECT nom FROM utilisateurs WHERE id=?");
            $stmt_nom2->execute([$uid]);
            $nom_cible = $stmt_nom2->fetchColumn();
            log_action_admin($pdo, $_SESSION['user_id'], 'changer_role',
                "Rôle de {$nom_cible} changé de '{$role_actuel}' vers '{$role}'");
        }

        header("Location: admin.php?page=utilisateurs");
        exit;
    }
}

// ─── STATISTIQUES ─────────────────────────────────────────────────────────────

$nb_etudiants    = $pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE role='etudiant'")->fetchColumn();
$nb_entreprises  = $pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE role='entreprise'")->fetchColumn();
$nb_offres       = $pdo->query("SELECT COUNT(*) FROM offres")->fetchColumn();
$nb_offres_open  = $pdo->query("SELECT COUNT(*) FROM offres WHERE statut='ouvert'")->fetchColumn();
$nb_candidatures = $pdo->query("SELECT COUNT(*) FROM candidatures")->fetchColumn();
$nb_acceptes     = $pdo->query("SELECT COUNT(*) FROM candidatures WHERE statut='accepte'")->fetchColumn();
$nb_refuses      = $pdo->query("SELECT COUNT(*) FROM candidatures WHERE statut='refuse'")->fetchColumn();
$nb_attente      = $pdo->query("SELECT COUNT(*) FROM candidatures WHERE statut='en_attente'")->fetchColumn();
$nb_rapports     = $pdo->query("SELECT COUNT(*) FROM rapports")->fetchColumn();

// Tous les utilisateurs
$utilisateurs = $pdo->query("SELECT * FROM utilisateurs ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

// Rapports reçus — tous les champs + nom étudiant
$rapports_raw = $pdo->query("
    SELECT r.id, r.etudiant_id, r.titre, r.contenu, r.type_rapport, r.semaine, r.created_at,
           u.nom AS etudiant_nom, u.prenom AS etudiant_prenom
    FROM rapports r
    JOIN utilisateurs u ON u.id = r.etudiant_id
    ORDER BY r.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Indexer les rapports par etudiant_id
$rapports_par_etudiant = [];
foreach ($rapports_raw as $r) {
    $rapports_par_etudiant[$r['etudiant_id']][] = $r;
}

// Offres avec stats candidatures
$offres_stats = $pdo->query("
    SELECT o.titre, u.nom AS entreprise, o.statut,
           COUNT(c.id) AS nb_candidatures,
           SUM(c.statut='accepte') AS nb_acceptes
    FROM offres o
    JOIN utilisateurs u ON u.id = o.entreprise_id
    LEFT JOIN candidatures c ON c.offre_id = o.id
    GROUP BY o.id
    ORDER BY o.created_at DESC
    LIMIT 20
")->fetchAll(PDO::FETCH_ASSOC);

// ─── DONNÉES SUPPLÉMENTAIRES POUR STATISTIQUES ────────────────────────────────

$cand_par_mois = $pdo->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') AS mois, COUNT(*) AS total
    FROM candidatures
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY mois ORDER BY mois ASC
")->fetchAll(PDO::FETCH_ASSOC);

$inscriptions_par_mois = $pdo->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') AS mois, COUNT(*) AS total
    FROM utilisateurs
    WHERE role='etudiant' AND created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY mois ORDER BY mois ASC
")->fetchAll(PDO::FETCH_ASSOC);

$offres_par_secteur = $pdo->query("
    SELECT COALESCE(NULLIF(secteur,''), 'Non défini') AS secteur, COUNT(*) AS total
    FROM offres GROUP BY secteur ORDER BY total DESC LIMIT 8
")->fetchAll(PDO::FETCH_ASSOC);

$top_entreprises = $pdo->query("
    SELECT u.nom, COUNT(c.id) AS nb_cand, SUM(c.statut='accepte') AS nb_acc
    FROM utilisateurs u
    JOIN offres o ON o.entreprise_id = u.id
    LEFT JOIN candidatures c ON c.offre_id = o.id
    WHERE u.role = 'entreprise'
    GROUP BY u.id ORDER BY nb_cand DESC LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

$top_etudiants = $pdo->query("
    SELECT u.nom, COUNT(c.id) AS nb_cand, SUM(c.statut='accepte') AS nb_acc
    FROM utilisateurs u
    LEFT JOIN candidatures c ON c.etudiant_id = u.id
    WHERE u.role = 'etudiant'
    GROUP BY u.id ORDER BY nb_cand DESC LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

$taux = $nb_candidatures > 0 ? round($nb_acceptes / $nb_candidatures * 100) : 0;

$mois_labels = []; $mois_cand = []; $all_months = [];
for ($i = 11; $i >= 0; $i--) {
    $m = date('Y-m', strtotime("-$i months"));
    $all_months[$m] = 0;
}
$cand_map = array_column($cand_par_mois, 'total', 'mois');
foreach ($all_months as $m => $v) {
    $mois_labels[] = date('M Y', strtotime($m . '-01'));
    $mois_cand[]   = intval($cand_map[$m] ?? 0);
}
$secteur_labels = array_column($offres_par_secteur, 'secteur');
$secteur_data   = array_column($offres_par_secteur, 'total');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administration – StageConnect</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', sans-serif; background: url('imageadmin.jpeg') no-repeat center center fixed; color: #111827; }

        .navbar {
            background: #7c3aed; color: white;
            padding: 0 28px; display: flex; align-items: center;
            justify-content: space-between; height: 58px;
            position: sticky; top: 0; z-index: 100;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }
        .navbar .brand { font-size: 20px; font-weight: 700; }
        .navbar a.logout {
            color: white; text-decoration: none;
            background: rgba(255,255,255,0.15);
            padding: 6px 14px; border-radius: 6px;
            font-size: 13px; margin-left: 16px;
        }
        .navbar a.logout:hover { background: rgba(255,255,255,0.25); }

        .layout { display: flex; min-height: calc(100vh - 58px); }

        .sidebar {
            width: 220px; background: white;
            border-right: 1px solid #e5e7eb;
            padding: 24px 0; flex-shrink: 0;
        }
        .sidebar a {
            display: flex; align-items: center; gap: 10px;
            padding: 12px 24px; text-decoration: none;
            color: #4b5563; font-size: 14px; font-weight: 500;
            border-left: 3px solid transparent; transition: all 0.15s;
        }
        .sidebar a:hover { background: #f9fafb; color: #7c3aed; }
        .sidebar a.active { background: #f5f3ff; color: #7c3aed; border-left-color: #7c3aed; font-weight: 600; }

        .content { flex: 1; padding: 28px; max-width: 1100px; }
        .page-title { font-size: 22px; font-weight: 700; margin-bottom: 20px; }

        .stats-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-bottom: 28px; }
        .stat-card { background: white; border-radius: 12px; border: 1px solid #e5e7eb; padding: 20px; text-align: center; }
        .stat-card .number { font-size: 36px; font-weight: 700; color: #7c3aed; }
        .stat-card .label  { font-size: 13px; color: #6b7280; margin-top: 4px; }

        .card { background: white; border-radius: 12px; border: 1px solid #e5e7eb; padding: 20px 22px; margin-bottom: 16px; }
        .card h3 { font-size: 16px; font-weight: 600; margin-bottom: 14px; }
        .meta { font-size: 13px; color: #6b7280; margin-bottom: 10px; }

        .badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-green  { background: #dcfce7; color: #166534; }
        .badge-purple { background: #f5f3ff; color: #6d28d9; }
        .badge-blue   { background: #dbeafe; color: #1e40af; }
        .badge-gray   { background: #f3f4f6; color: #6b7280; }
        .badge-yellow { background: #fef9c3; color: #854d0e; }
        .badge-red    { background: #fee2e2; color: #991b1b; }

        .btn { padding: 6px 14px; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; font-weight: 600; }
        .btn-danger  { background: #fee2e2; color: #991b1b; }
        .btn-primary { background: #7c3aed; color: white; }
        .btn-primary:hover { background: #6d28d9; }

        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th { text-align: left; font-weight: 600; padding: 10px 12px; background: #f9fafb; border-bottom: 1px solid #e5e7eb; color: #374151; }
        td { padding: 10px 12px; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
        select { padding: 5px 8px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 13px; }
        .empty { text-align: center; color: #9ca3af; padding: 40px 0; font-size: 15px; }

        .etu-card {
            background: white; border-radius: 14px;
            border: 1px solid #e5e7eb; padding: 18px 20px;
            margin-bottom: 12px;
            transition: box-shadow 0.2s, border-color 0.2s;
            animation: fadeUp 0.3s ease both;
        }
        .etu-card:hover { box-shadow: 0 4px 16px rgba(0,0,0,0.07); border-color: #ddd6fe; }

        .user-card {
            background: white; border-radius: 14px;
            border: 1px solid #e5e7eb; padding: 18px 20px;
            margin-bottom: 12px;
            transition: box-shadow 0.2s, border-color 0.2s;
            animation: fadeUp 0.3s ease both;
        }
        .user-card:hover { box-shadow: 0 4px 16px rgba(0,0,0,0.07); border-color: #ddd6fe; }

        /* ══ RAPPORTS DANS SUIVI ══ */
        .rapport-section {
            margin-top: 14px;
            border-top: 2px solid #f3f4f6;
            padding-top: 12px;
        }
        .rapport-toggle {
            display: inline-flex; align-items: center; gap: 8px;
            cursor: pointer; user-select: none;
            font-size: 13px; font-weight: 700; color: #7c3aed;
            background: #f5f3ff; border: 1px solid #ddd6fe;
            border-radius: 8px; padding: 7px 14px;
            transition: background 0.15s;
        }
        .rapport-toggle:hover { background: #ede9fe; }
        .rapport-toggle .badge-count {
            background: #7c3aed; color: white;
            border-radius: 20px; font-size: 11px;
            padding: 1px 7px; font-weight: 800;
        }
        .rapport-list { display: none; margin-top: 12px; }
        .rapport-list.open { display: block; }

        /* ── Carte rapport individuelle ── */
        .rapport-item {
            background: #fafafa;
            border: 1px solid #e5e7eb;
            border-left: 4px solid #7c3aed;
            border-radius: 10px;
            padding: 16px 18px;
            margin-bottom: 12px;
        }
        /* En-tête : titre + badges */
        .rapport-item-header {
            display: flex; align-items: flex-start;
            justify-content: space-between; flex-wrap: wrap;
            gap: 8px; margin-bottom: 10px;
        }
        .rapport-item-header h3 {
            font-size: 15px; font-weight: 700; color: #111827; margin: 0;
            flex: 1;
        }
        .rapport-badges { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
        .badge-type {
            font-size: 11px; font-weight: 700; padding: 3px 10px;
            border-radius: 20px; background: #f5f3ff; color: #6d28d9;
            border: 1px solid #ddd6fe;
        }
        .badge-semaine {
            font-size: 11px; font-weight: 700; padding: 3px 10px;
            border-radius: 20px; background: #dbeafe; color: #1e40af;
            border: 1px solid #bfdbfe;
        }
        /* Méta auteur + date */
        .rapport-meta {
            display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
            font-size: 12px; color: #6b7280;
            background: white; border: 1px solid #f3f4f6;
            border-radius: 7px; padding: 7px 12px;
            margin-bottom: 12px;
        }
        .rapport-meta span { display: flex; align-items: center; gap: 4px; }
        .rapport-meta .sep { color: #d1d5db; }
        /* Contenu */
        .rapport-contenu-label {
            font-size: 10px; font-weight: 700; color: #9ca3af;
            text-transform: uppercase; letter-spacing: 0.8px;
            margin-bottom: 8px;
        }
        .rapport-contenu {
            font-size: 14px; color: #374151; line-height: 1.75;
            white-space: pre-wrap; word-break: break-word;
            background: white; border: 1px solid #e5e7eb;
            border-radius: 8px; padding: 14px 16px;
        }

        /* ══ STATS ══ */
        .kpi-grid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
            gap: 14px; margin-bottom: 24px;
        }
        .kpi-card {
            background: white; border-radius: 14px; border: 1px solid #e5e7eb;
            padding: 18px 16px; display: flex; flex-direction: column; gap: 6px;
            transition: box-shadow 0.2s, transform 0.2s; animation: fadeUp 0.4s ease both;
        }
        .kpi-card:hover { box-shadow: 0 6px 20px rgba(0,0,0,0.08); transform: translateY(-2px); }
        .kpi-icon { width: 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; margin-bottom: 4px; }
        .kpi-num  { font-size: 28px; font-weight: 800; line-height: 1; }
        .kpi-lbl  { font-size: 12px; color: #6b7280; font-weight: 500; }
        .kpi-sub  { font-size: 11px; color: #9ca3af; }

        .kpi-purple .kpi-icon { background: #f5f3ff; } .kpi-purple .kpi-num { color: #7c3aed; }
        .kpi-green  .kpi-icon { background: #dcfce7; } .kpi-green  .kpi-num { color: #166534; }
        .kpi-blue   .kpi-icon { background: #dbeafe; } .kpi-blue   .kpi-num { color: #1d4ed8; }
        .kpi-orange .kpi-icon { background: #fef3c7; } .kpi-orange .kpi-num { color: #b45309; }
        .kpi-red    .kpi-icon { background: #fee2e2; } .kpi-red    .kpi-num { color: #991b1b; }
        .kpi-teal   .kpi-icon { background: #ccfbf1; } .kpi-teal   .kpi-num { color: #0f766e; }

        .charts-row { display: grid; grid-template-columns: 2fr 1fr; gap: 16px; margin-bottom: 16px; }
        .chart-card { background: white; border-radius: 14px; border: 1px solid #e5e7eb; padding: 20px 22px; animation: fadeUp 0.4s ease both; }
        .chart-card h3 { font-size: 15px; font-weight: 700; color: #111827; margin-bottom: 4px; }
        .chart-card .chart-sub { font-size: 12px; color: #9ca3af; margin-bottom: 16px; }
        .chart-wrap { position: relative; }

        .prog-list { display: flex; flex-direction: column; gap: 12px; }
        .prog-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px; }
        .prog-label { font-size: 13px; font-weight: 600; color: #374151; }
        .prog-val   { font-size: 13px; font-weight: 700; color: #7c3aed; }
        .prog-bar   { height: 8px; background: #f3f4f6; border-radius: 99px; overflow: hidden; }
        .prog-fill  { height: 100%; border-radius: 99px; background: linear-gradient(90deg, #7c3aed, #a855f7); transition: width 1s ease; }

        .top-list { list-style: none; }
        .top-item { display: flex; align-items: center; gap: 12px; padding: 10px 0; border-bottom: 1px solid #f3f4f6; }
        .top-item:last-child { border-bottom: none; }
        .top-rank { width: 26px; height: 26px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 800; flex-shrink: 0; }
        .rank-1 { background: #fef9c3; color: #854d0e; }
        .rank-2 { background: #f1f5f9; color: #475569; }
        .rank-3 { background: #fef3c7; color: #92400e; }
        .rank-other { background: #f3f4f6; color: #6b7280; }
        .top-name { flex: 1; font-size: 13px; font-weight: 600; }
        .top-meta { font-size: 12px; color: #9ca3af; }

        .donut-center { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); text-align: center; pointer-events: none; }
        .donut-pct { font-size: 28px; font-weight: 800; color: #7c3aed; line-height: 1; }
        .donut-lbl { font-size: 11px; color: #6b7280; margin-top: 2px; }

        .statut-row { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 24px; }
        .statut-chip { flex: 1; min-width: 100px; background: white; border-radius: 12px; border: 1px solid #e5e7eb; padding: 14px 16px; display: flex; flex-direction: column; gap: 4px; text-align: center; }
        .statut-chip .sc-num { font-size: 24px; font-weight: 800; line-height: 1; }
        .statut-chip .sc-lbl { font-size: 11px; color: #6b7280; }
        .sc-attente .sc-num { color: #d97706; }
        .sc-accepte .sc-num { color: #16a34a; }
        .sc-refuse  .sc-num { color: #dc2626; }

        /* ── Bandeau alertes sécurité ── */
        .alert-banner {
            padding: 11px 16px; border-radius: 8px; margin-bottom: 16px;
            font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 8px;
        }
        .alert-danger  { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .alert-success { background: #dcfce7; color: #166534; border: 1px solid #86efac; }

        /* ── Modal confirmation suppression ── */
        .modal-overlay {
            display: none; position: fixed; inset: 0;
            background: rgba(0,0,0,0.45); z-index: 200;
            align-items: center; justify-content: center;
        }
        .modal-overlay.open { display: flex; }
        .modal-box {
            background: white; border-radius: 16px; padding: 28px 30px;
            max-width: 400px; width: 90%; box-shadow: 0 20px 60px rgba(0,0,0,0.2);
            animation: fadeUp 0.2s ease;
        }
        .modal-box h3 { font-size: 17px; font-weight: 700; margin-bottom: 8px; color: #111827; }
        .modal-box p  { font-size: 14px; color: #6b7280; margin-bottom: 22px; line-height: 1.6; }
        .modal-actions { display: flex; gap: 10px; justify-content: flex-end; }
        .btn-cancel { padding: 8px 18px; border: 1.5px solid #e5e7eb; border-radius: 7px; background: white; color: #374151; font-size: 13px; font-weight: 600; cursor: pointer; }
        .btn-confirm-del { padding: 8px 18px; border: none; border-radius: 7px; background: #dc2626; color: white; font-size: 13px; font-weight: 700; cursor: pointer; }
        .btn-confirm-del:hover { background: #b91c1c; }

        @keyframes fadeUp { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: translateY(0); } }

        @media (max-width: 700px) {
            .stats-grid  { grid-template-columns: 1fr 1fr; }
            .kpi-grid    { grid-template-columns: repeat(2, 1fr); }
            .charts-row  { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<nav class="navbar">
    <span class="brand">🛡️ StageConnect Admin</span>
    <div style="display:flex;align-items:center">
        <span style="font-size:14px;opacity:.9">Bonjour, <?= htmlspecialchars($user_nom) ?></span>
        <a href="logout.php" class="logout">Déconnexion</a>
    </div>
</nav>

<!-- ══ MODAL CONFIRMATION SUPPRESSION ══ -->
<div class="modal-overlay" id="modalSupprimer">
    <div class="modal-box">
        <h3>🗑 Confirmer la suppression</h3>
        <p>Vous êtes sur le point de supprimer <strong id="modalNomUser"></strong>.<br>Cette action est <strong>irréversible</strong>. Êtes-vous sûr ?</p>
        <div class="modal-actions">
            <button class="btn-cancel" onclick="fermerModal()">Annuler</button>
            <form id="formSupprimer" method="POST" style="margin:0">
                <input type="hidden" name="action" value="supprimer_utilisateur">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="user_id" id="modalUserId">
                <button type="submit" class="btn-confirm-del">Oui, supprimer</button>
            </form>
        </div>
    </div>
</div>

<div class="layout">
    <nav class="sidebar">
        <a href="?page=tableau_de_bord" class="<?= $page==='tableau_de_bord' ?'active':'' ?>"><span>📊</span> Tableau de bord</a>
        <a href="?page=utilisateurs"    class="<?= $page==='utilisateurs'    ?'active':'' ?>"><span>👥</span> Gérer utilisateurs</a>
        <a href="?page=etudiants_suivi" class="<?= $page==='etudiants_suivi' ?'active':'' ?>"><span>🎓</span> Suivi étudiants</a>
        <a href="?page=statistiques"    class="<?= $page==='statistiques'    ?'active':'' ?>"><span>📈</span> Statistiques</a>
    </nav>

    <main class="content">

        <!-- ════════════════ TABLEAU DE BORD ════════════════ -->
        <?php if ($page === 'tableau_de_bord'): ?>
        <h2 class="page-title">Tableau de bord</h2>
        <div class="stats-grid">
            <div class="stat-card"><div class="number"><?= $nb_etudiants ?></div><div class="label">Étudiants inscrits</div></div>
            <div class="stat-card"><div class="number"><?= $nb_entreprises ?></div><div class="label">Entreprises</div></div>
            <div class="stat-card"><div class="number"><?= $nb_offres ?></div><div class="label">Offres de stage</div></div>
            <div class="stat-card"><div class="number"><?= $nb_candidatures ?></div><div class="label">Candidatures</div></div>
            <div class="stat-card"><div class="number"><?= $nb_acceptes ?></div><div class="label">Stages accordés</div></div>
            <div class="stat-card"><div class="number"><?= $nb_rapports ?></div><div class="label">Rapports reçus</div></div>
        </div>
        <div class="card">
            <h3>Dernières offres</h3>
            <table>
                <thead><tr><th>Titre</th><th>Entreprise</th><th>Candidatures</th><th>Acceptés</th><th>Statut</th></tr></thead>
                <tbody>
                <?php foreach ($offres_stats as $o): ?>
                <tr>
                    <td><?= htmlspecialchars($o['titre']) ?></td>
                    <td><?= htmlspecialchars($o['entreprise']) ?></td>
                    <td><?= $o['nb_candidatures'] ?></td>
                    <td><?= $o['nb_acceptes'] ?></td>
                    <td><span class="badge <?= $o['statut']==='ouvert'?'badge-green':'badge-gray' ?>"><?= ucfirst($o['statut']) ?></span></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- ════════════════ UTILISATEURS ════════════════ -->
        <?php elseif ($page === 'utilisateurs'): ?>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:22px;flex-wrap:wrap;gap:12px">
            <div>
                <h2 class="page-title" style="margin-bottom:4px">👥 Gérer les utilisateurs</h2>
                <p style="font-size:13px;color:#6b7280"><?= count($utilisateurs) ?> utilisateur<?= count($utilisateurs) > 1 ? 's' : '' ?> inscrits sur la plateforme</p>
            </div>
        </div>

        <!-- ── Alertes de sécurité ── -->
        <?php if (isset($_GET['erreur'])): ?>
            <?php
            $msg_err = match($_GET['erreur']) {
                'self_delete'   => '🚫 Vous ne pouvez pas supprimer votre propre compte administrateur.',
                'self_role'     => '🚫 Vous ne pouvez pas modifier votre propre rôle.',
                'dernier_admin' => '⚠️ Impossible : il doit toujours rester au moins un administrateur sur la plateforme.',
                default         => '❌ Une erreur de sécurité est survenue.'
            };
            ?>
            <div class="alert-banner alert-danger"><?= $msg_err ?></div>
        <?php endif; ?>
        <?php if (isset($_GET['succes']) && $_GET['succes'] === 'supprime'): ?>
            <div class="alert-banner alert-success">✅ Utilisateur supprimé avec succès.</div>
        <?php endif; ?>

        <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:22px">
            <?php
            $nb_admins = count(array_filter($utilisateurs, fn($u) => $u['role']==='admin'));
            $nb_ents   = count(array_filter($utilisateurs, fn($u) => $u['role']==='entreprise'));
            $nb_etus   = count(array_filter($utilisateurs, fn($u) => $u['role']==='etudiant'));
            ?>
            <div style="flex:1;min-width:110px;background:white;border-radius:12px;border:1px solid #e5e7eb;padding:14px 16px;text-align:center">
                <div style="font-size:22px;font-weight:800;color:#7c3aed"><?= count($utilisateurs) ?></div>
                <div style="font-size:11px;color:#6b7280;margin-top:2px">Total</div>
            </div>
            <div style="flex:1;min-width:110px;background:white;border-radius:12px;border:1px solid #e5e7eb;padding:14px 16px;text-align:center">
                <div style="font-size:22px;font-weight:800;color:#1d4ed8"><?= $nb_etus ?></div>
                <div style="font-size:11px;color:#6b7280;margin-top:2px">🎓 Étudiants</div>
            </div>
            <div style="flex:1;min-width:110px;background:white;border-radius:12px;border:1px solid #e5e7eb;padding:14px 16px;text-align:center">
                <div style="font-size:22px;font-weight:800;color:#059669"><?= $nb_ents ?></div>
                <div style="font-size:11px;color:#6b7280;margin-top:2px">🏢 Entreprises</div>
            </div>
            <div style="flex:1;min-width:110px;background:white;border-radius:12px;border:1px solid #e5e7eb;padding:14px 16px;text-align:center">
                <div style="font-size:22px;font-weight:800;color:#7c3aed"><?= $nb_admins ?></div>
                <div style="font-size:11px;color:#6b7280;margin-top:2px">🛡️ Admins</div>
            </div>
        </div>
        <div style="background:white;border-radius:10px;border:1px solid #e5e7eb;padding:14px 18px;margin-bottom:18px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            <input type="text" id="searchUser" placeholder="🔍 Rechercher par nom ou email..."
                   oninput="filterUsers()"
                   style="flex:2;min-width:180px;padding:8px 12px;border:1.5px solid #e5e7eb;border-radius:7px;font-size:13px;outline:none;font-family:'Segoe UI',sans-serif">
            <select id="filterRole" onchange="filterUsers()"
                    style="flex:1;min-width:140px;padding:8px 12px;border:1.5px solid #e5e7eb;border-radius:7px;font-size:13px;outline:none;background:white;font-family:'Segoe UI',sans-serif">
                <option value="">Tous les rôles</option>
                <option value="etudiant">🎓 Étudiant</option>
                <option value="entreprise">🏢 Entreprise</option>
                <option value="admin">🛡️ Admin</option>
            </select>
            <span id="userCount" style="font-size:13px;color:#6b7280;white-space:nowrap"><?= count($utilisateurs) ?> résultat<?= count($utilisateurs) > 1 ? 's' : '' ?></span>
        </div>
        <div id="userCards">
        <?php
        $role_colors = [
            'admin'      => ['bg'=>'#f5f3ff','color'=>'#6d28d9','icon'=>'🛡️','label'=>'Admin'],
            'entreprise' => ['bg'=>'#dcfce7','color'=>'#166534','icon'=>'🏢','label'=>'Entreprise'],
            'etudiant'   => ['bg'=>'#dbeafe','color'=>'#1e40af','icon'=>'🎓','label'=>'Étudiant'],
        ];
        $avatar_colors_u = ['#7c3aed','#1d4ed8','#059669','#b45309','#dc2626','#0f766e'];
        $ci = 0;
        foreach ($utilisateurs as $u):
            $rc  = $role_colors[$u['role']] ?? $role_colors['etudiant'];
            $av  = $avatar_colors_u[$ci % count($avatar_colors_u)];
            $ini = mb_strtoupper(mb_substr($u['nom'] ?? 'U', 0, 1));
            $ci++;
            $is_me = ($u['id'] == $_SESSION['user_id']);
            // Vérifier si c'est le dernier admin (pour bloquer le changement de rôle)
            $is_last_admin = ($u['role'] === 'admin' && $nb_admins <= 1);
        ?>
        <div class="user-card" data-role="<?= $u['role'] ?>" data-search="<?= strtolower(htmlspecialchars($u['nom'].' '.$u['email'])) ?>">
            <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap">
                <div style="width:48px;height:48px;border-radius:50%;background:<?= $av ?>;display:flex;align-items:center;justify-content:center;font-size:18px;font-weight:800;color:white;flex-shrink:0;box-shadow:0 3px 10px rgba(0,0,0,0.12)"><?= $ini ?></div>
                <div style="flex:1;min-width:160px">
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:3px">
                        <span style="font-size:15px;font-weight:700;color:#111827"><?= htmlspecialchars($u['nom']) ?></span>
                        <?php if ($is_me): ?>
                        <span style="font-size:10px;font-weight:700;background:#f5f3ff;color:#7c3aed;padding:2px 8px;border-radius:20px;border:1px solid #ddd6fe">Vous</span>
                        <?php endif; ?>
                    </div>
                    <div style="font-size:13px;color:#6b7280">📧 <?= htmlspecialchars($u['email']) ?></div>
                    <div style="font-size:11px;color:#9ca3af;margin-top:2px">📅 Inscrit le <?= date('d/m/Y', strtotime($u['created_at'])) ?></div>
                </div>
                <div><span style="background:<?= $rc['bg'] ?>;color:<?= $rc['color'] ?>;font-size:12px;font-weight:700;padding:5px 12px;border-radius:20px"><?= $rc['icon'] ?> <?= $rc['label'] ?></span></div>
                <div style="min-width:160px">
                    <div style="font-size:10px;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:0.8px;margin-bottom:5px">Changer le rôle</div>
                    <?php if ($is_me || $is_last_admin): ?>
                        <!-- SÉCURITÉ : Pas de changement de rôle pour soi-même ou le dernier admin -->
                        <div style="padding:7px 10px;border:1.5px solid #f3f4f6;border-radius:7px;font-size:12px;color:#9ca3af;background:#f9fafb;font-style:italic">
                            <?= $is_me ? '🔒 Votre propre rôle' : '🔒 Dernier admin' ?>
                        </div>
                    <?php else: ?>
                    <form method="POST">
                        <input type="hidden" name="action" value="changer_role">
                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <select name="role" onchange="this.form.submit()" style="width:100%;padding:7px 10px;border:1.5px solid #e5e7eb;border-radius:7px;font-size:13px;outline:none;background:white;font-family:'Segoe UI',sans-serif;cursor:pointer">
                            <option value="etudiant"   <?= $u['role']==='etudiant'   ?'selected':'' ?>>🎓 Étudiant</option>
                            <option value="entreprise" <?= $u['role']==='entreprise' ?'selected':'' ?>>🏢 Entreprise</option>
                            <option value="admin"      <?= $u['role']==='admin'      ?'selected':'' ?>>🛡️ Admin</option>
                        </select>
                    </form>
                    <?php endif; ?>
                </div>
                <div>
                <?php if (!$is_me): ?>
                    <!-- SÉCURITÉ : Modal de confirmation au lieu de confirm() basique -->
                    <button type="button"
                        onclick="ouvrirModal(<?= $u['id'] ?>, '<?= addslashes(htmlspecialchars($u['nom'])) ?>')"
                        style="padding:8px 14px;background:#fee2e2;color:#991b1b;border:1px solid #fca5a5;border-radius:7px;font-size:13px;font-weight:700;cursor:pointer;font-family:'Segoe UI',sans-serif"
                        onmouseover="this.style.background='#fecaca'" onmouseout="this.style.background='#fee2e2'">
                        🗑 Supprimer
                    </button>
                <?php else: ?>
                    <span style="font-size:12px;color:#9ca3af;font-style:italic">—</span>
                <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
        <script>
        function filterUsers() {
            const q = document.getElementById('searchUser').value.toLowerCase();
            const role = document.getElementById('filterRole').value;
            const cards = document.querySelectorAll('#userCards .user-card');
            let visible = 0;
            cards.forEach(card => {
                const show = (!q || card.dataset.search.includes(q)) && (!role || card.dataset.role === role);
                card.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            document.getElementById('userCount').textContent = visible + ' résultat' + (visible > 1 ? 's' : '');
        }
        // ── Modal suppression ──
        function ouvrirModal(userId, nom) {
            document.getElementById('modalUserId').value = userId;
            document.getElementById('modalNomUser').textContent = nom;
            document.getElementById('modalSupprimer').classList.add('open');
        }
        function fermerModal() {
            document.getElementById('modalSupprimer').classList.remove('open');
        }
        // Fermer si clic en dehors du modal
        document.getElementById('modalSupprimer').addEventListener('click', function(e) {
            if (e.target === this) fermerModal();
        });
        // ── Déconnexion auto après 30 min d'inactivité (côté JS) ──
        let idleTimer;
        function resetIdleTimer() {
            clearTimeout(idleTimer);
            idleTimer = setTimeout(() => {
                window.location.href = 'logout.php?raison=inactivite';
            }, 1800000); // 30 min
        }
        ['mousemove','keydown','click','scroll'].forEach(e => document.addEventListener(e, resetIdleTimer));
        resetIdleTimer();
        </script>

        <!-- ════════════════ SUIVI ÉTUDIANTS ════════════════ -->
        <?php elseif ($page === 'etudiants_suivi'): ?>
        <?php
        $etudiants_suivi = $pdo->query("
            SELECT u.id, u.nom, u.prenom, u.email, u.telephone, u.created_at,
                   COUNT(c.id)                  AS nb_candidatures,
                   SUM(c.statut='accepte')      AS nb_acceptes,
                   SUM(c.statut='en_attente')   AS nb_attente,
                   SUM(c.statut='refuse')       AS nb_refuses,
                   cu.filiere_licence, cu.filiere_master,
                   cu.etablissement_licence, cu.etablissement_master,
                   cu.niveau_licence, cu.niveau_master,
                   cu.competences
            FROM utilisateurs u
            LEFT JOIN candidatures c ON c.etudiant_id = u.id
            LEFT JOIN cursus cu ON cu.etudiant_id = u.id
            WHERE u.role = 'etudiant'
            GROUP BY u.id
            ORDER BY u.created_at DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
        $total_etu    = count($etudiants_suivi);
        $etu_actifs   = count(array_filter($etudiants_suivi, fn($e) => $e['nb_acceptes'] > 0));
        $etu_candidat = count(array_filter($etudiants_suivi, fn($e) => $e['nb_candidatures'] > 0));
        ?>

        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:22px;flex-wrap:wrap;gap:12px">
            <div>
                <h2 class="page-title" style="margin-bottom:4px">🎓 Suivi des étudiants</h2>
                <p style="font-size:13px;color:#6b7280">Vue complète de tous les étudiants inscrits</p>
            </div>
        </div>

        <!-- Stats rapides -->
        <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:22px">
            <div style="flex:1;min-width:110px;background:white;border-radius:12px;border:1px solid #e5e7eb;padding:14px 16px;text-align:center">
                <div style="font-size:22px;font-weight:800;color:#7c3aed"><?= $total_etu ?></div>
                <div style="font-size:11px;color:#6b7280;margin-top:2px">Total inscrits</div>
            </div>
            <div style="flex:1;min-width:110px;background:white;border-radius:12px;border:1px solid #e5e7eb;padding:14px 16px;text-align:center">
                <div style="font-size:22px;font-weight:800;color:#1d4ed8"><?= $etu_candidat ?></div>
                <div style="font-size:11px;color:#6b7280;margin-top:2px">📨 Ont postulé</div>
            </div>
            <div style="flex:1;min-width:110px;background:white;border-radius:12px;border:1px solid #e5e7eb;padding:14px 16px;text-align:center">
                <div style="font-size:22px;font-weight:800;color:#166534"><?= $etu_actifs ?></div>
                <div style="font-size:11px;color:#6b7280;margin-top:2px">✅ En stage</div>
            </div>
            <div style="flex:1;min-width:110px;background:white;border-radius:12px;border:1px solid #e5e7eb;padding:14px 16px;text-align:center">
                <div style="font-size:22px;font-weight:800;color:#854d0e"><?= $total_etu - $etu_candidat ?></div>
                <div style="font-size:11px;color:#6b7280;margin-top:2px">⏸ Inactifs</div>
            </div>
            <div style="flex:1;min-width:110px;background:white;border-radius:12px;border:1px solid #e5e7eb;padding:14px 16px;text-align:center">
                <div style="font-size:22px;font-weight:800;color:#7c3aed"><?= $nb_rapports ?></div>
                <div style="font-size:11px;color:#6b7280;margin-top:2px">📄 Rapports reçus</div>
            </div>
        </div>

        <!-- Recherche + filtre -->
        <div style="background:white;border-radius:10px;border:1px solid #e5e7eb;padding:14px 18px;margin-bottom:18px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            <input type="text" id="searchEtu" placeholder="🔍 Rechercher par nom, email, filière..."
                   oninput="filterEtu()"
                   style="flex:2;min-width:180px;padding:8px 12px;border:1.5px solid #e5e7eb;border-radius:7px;font-size:13px;outline:none;font-family:'Segoe UI',sans-serif">
            <select id="filterEtuStatut" onchange="filterEtu()"
                    style="flex:1;min-width:150px;padding:8px 12px;border:1.5px solid #e5e7eb;border-radius:7px;font-size:13px;outline:none;background:white;font-family:'Segoe UI',sans-serif">
                <option value="">Tous les statuts</option>
                <option value="actif">✅ En stage</option>
                <option value="candidat">📨 A postulé</option>
                <option value="inactif">⏸ Inactif</option>
            </select>
            <span id="etuCount" style="font-size:13px;color:#6b7280;white-space:nowrap"><?= $total_etu ?> étudiant<?= $total_etu > 1 ? 's' : '' ?></span>
        </div>

        <?php if (empty($etudiants_suivi)): ?>
        <div style="background:white;border-radius:14px;border:1px solid #e5e7eb;padding:50px 20px;text-align:center">
            <div style="font-size:40px;margin-bottom:10px">🎓</div>
            <div style="font-size:15px;color:#9ca3af">Aucun étudiant inscrit pour le moment.</div>
        </div>
        <?php else: ?>

        <div id="etuCards">
        <?php
        $av_colors = ['#7c3aed','#1d4ed8','#059669','#b45309','#dc2626','#0f766e','#be185d'];
        $aci = 0;

        // Labels lisibles pour type_rapport
        $type_labels = [
            'rapport'         => ['icon'=>'📝','label'=>'Rapport de stage', 'bg'=>'#f5f3ff','color'=>'#6d28d9','border'=>'#ddd6fe'],
            'journal'         => ['icon'=>'📅','label'=>'Journal de bord',  'bg'=>'#dbeafe','color'=>'#1e40af','border'=>'#bfdbfe'],
            'rapport_mensuel' => ['icon'=>'📆','label'=>'Rapport mensuel',  'bg'=>'#dcfce7','color'=>'#166534','border'=>'#bbf7d0'],
            'rapport_final'   => ['icon'=>'🏁','label'=>'Rapport final',    'bg'=>'#fef9c3','color'=>'#854d0e','border'=>'#fde68a'],
            'bilan'           => ['icon'=>'📊','label'=>'Bilan',            'bg'=>'#ccfbf1','color'=>'#0f766e','border'=>'#99f6e4'],
        ];

        foreach ($etudiants_suivi as $e):
            $filiere  = $e['filiere_master']       ?: ($e['filiere_licence']       ?: null);
            $etab     = $e['etablissement_master']  ?: ($e['etablissement_licence']  ?: null);
            $niveau   = $e['niveau_master']         ?: ($e['niveau_licence']         ?: null);
            $ini      = mb_strtoupper(mb_substr(($e['prenom'] ?? $e['nom']), 0, 1) . mb_substr($e['nom'], -1 === mb_strrpos($e['nom'],' ') ? 1 : mb_strrpos($e['nom'],' ')+1, 1));
            $av_col   = $av_colors[$aci % count($av_colors)]; $aci++;
            $skills   = $e['competences'] ? array_filter(array_map('trim', explode(',', $e['competences']))) : [];
            $sk_show  = array_slice($skills, 0, 4);
            $sk_rest  = max(0, count($skills) - 4);

            if ($e['nb_acceptes'] > 0)        { $statut_label='✅ En stage';   $statut_bg='#dcfce7'; $statut_color='#166534'; $etu_statut='actif'; }
            elseif ($e['nb_candidatures'] > 0) { $statut_label='📨 A postulé'; $statut_bg='#dbeafe'; $statut_color='#1e40af'; $etu_statut='candidat'; }
            else                               { $statut_label='⏸ Inactif';    $statut_bg='#f3f4f6'; $statut_color='#6b7280'; $etu_statut='inactif'; }
            $taux_etu = $e['nb_candidatures'] > 0 ? round($e['nb_acceptes'] / $e['nb_candidatures'] * 100) : 0;

            $rapports_etu    = $rapports_par_etudiant[$e['id']] ?? [];
            $nb_rapports_etu = count($rapports_etu);
            $tid             = 'rap_' . $e['id'];
        ?>
        <div class="etu-card" data-statut="<?= $etu_statut ?>"
             data-search="<?= strtolower(htmlspecialchars($e['nom'].' '.($e['prenom']??'').' '.$e['email'].' '.($filiere??'').' '.($etab??''))) ?>">

            <div style="display:flex;align-items:flex-start;gap:14px;margin-bottom:14px;flex-wrap:wrap">

                <!-- Avatar -->
                <div style="width:50px;height:50px;border-radius:50%;background:<?= $av_col ?>;display:flex;align-items:center;justify-content:center;font-size:18px;font-weight:800;color:white;flex-shrink:0;box-shadow:0 3px 10px rgba(0,0,0,0.12)">
                    <?= htmlspecialchars($ini) ?>
                </div>

                <!-- Infos -->
                <div style="flex:1;min-width:160px">
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:3px">
                        <span style="font-size:15px;font-weight:700;color:#111827">
                            <?= htmlspecialchars(($e['prenom'] ? $e['prenom'].' ' : '') . $e['nom']) ?>
                        </span>
                        <span style="background:<?= $statut_bg ?>;color:<?= $statut_color ?>;font-size:11px;font-weight:700;padding:3px 9px;border-radius:20px">
                            <?= $statut_label ?>
                        </span>
                    </div>
                    <div style="font-size:13px;color:#6b7280">📧 <?= htmlspecialchars($e['email']) ?></div>
                    <?php if ($filiere || $etab): ?>
                    <div style="font-size:12px;color:#9ca3af;margin-top:2px">
                        <?php if ($filiere): ?>📚 <?= htmlspecialchars($filiere) ?><?php endif; ?>
                        <?php if ($etab): ?> &nbsp;·&nbsp; 🏛 <?= htmlspecialchars($etab) ?><?php endif; ?>
                        <?php if ($niveau): ?> &nbsp;·&nbsp; 🎓 <?= htmlspecialchars($niveau) ?><?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <div style="font-size:11px;color:#9ca3af;margin-top:2px">📅 Inscrit le <?= date('d/m/Y', strtotime($e['created_at'])) ?></div>
                </div>

                <!-- Compteurs -->
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                    <div style="text-align:center;background:#f5f3ff;border-radius:10px;padding:8px 14px">
                        <div style="font-size:18px;font-weight:800;color:#7c3aed;line-height:1"><?= $e['nb_candidatures'] ?></div>
                        <div style="font-size:10px;color:#6b7280;margin-top:2px">Candidatures</div>
                    </div>
                    <div style="text-align:center;background:#dcfce7;border-radius:10px;padding:8px 14px">
                        <div style="font-size:18px;font-weight:800;color:#166534;line-height:1"><?= $e['nb_acceptes'] ?></div>
                        <div style="font-size:10px;color:#6b7280;margin-top:2px">Acceptées</div>
                    </div>
                    <div style="text-align:center;background:#fef9c3;border-radius:10px;padding:8px 14px">
                        <div style="font-size:18px;font-weight:800;color:#854d0e;line-height:1"><?= $e['nb_attente'] ?></div>
                        <div style="font-size:10px;color:#6b7280;margin-top:2px">En attente</div>
                    </div>
                </div>
            </div>

            <?php if (!empty($sk_show)): ?>
            <div style="display:flex;flex-wrap:wrap;gap:5px;margin-bottom:12px">
                <?php foreach ($sk_show as $sk): ?>
                <span style="padding:3px 9px;border-radius:5px;font-size:11px;font-weight:600;background:#dbeafe;color:#1e40af">⚡ <?= htmlspecialchars($sk) ?></span>
                <?php endforeach; ?>
                <?php if ($sk_rest > 0): ?>
                <span style="padding:3px 9px;border-radius:5px;font-size:11px;font-weight:600;background:#f3f4f6;color:#6b7280">+<?= $sk_rest ?> autres</span>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($e['nb_candidatures'] > 0): ?>
            <div style="display:flex;align-items:center;gap:10px;padding-top:10px;border-top:1px solid #f3f4f6">
                <span style="font-size:11px;color:#9ca3af;white-space:nowrap">Taux d'acceptation</span>
                <div style="flex:1;height:6px;background:#f3f4f6;border-radius:99px">
                    <div style="height:100%;width:<?= $taux_etu ?>%;background:linear-gradient(90deg,#7c3aed,#a855f7);border-radius:99px"></div>
                </div>
                <span style="font-size:12px;font-weight:800;color:#7c3aed;white-space:nowrap"><?= $taux_etu ?>%</span>
            </div>
            <?php endif; ?>

            <!-- ══════════ RAPPORTS DE L'ÉTUDIANT ══════════ -->
            <div class="rapport-section">
                <?php if ($nb_rapports_etu > 0): ?>

                <div class="rapport-toggle" onclick="toggleRapports('<?= $tid ?>', this)">
                    <span>📄 Rapports reçus</span>
                    <span class="badge-count"><?= $nb_rapports_etu ?></span>
                    <span id="arrow_<?= $tid ?>" style="font-size:11px;opacity:.7">▼</span>
                </div>

                <div class="rapport-list" id="<?= $tid ?>">
                <?php foreach ($rapports_etu as $idx => $r):
                    $tr_key = trim($r['type_rapport'] ?? 'rapport');
                    $tr     = $type_labels[$tr_key] ?? ['icon'=>'📄','label'=>ucfirst($tr_key),'bg'=>'#f5f3ff','color'=>'#6d28d9','border'=>'#ddd6fe'];
                    $has_semaine = !empty($r['semaine']) && intval($r['semaine']) > 0;
                ?>
                <div class="rapport-item">

                    <!-- En-tête titre + badges -->
                    <div class="rapport-item-header">
                        <h3>
                            <?php if ($r['titre']): ?>
                                <?= htmlspecialchars($r['titre']) ?>
                            <?php else: ?>
                                <span style="color:#9ca3af;font-style:italic">Sans titre</span>
                            <?php endif; ?>
                        </h3>
                        <div class="rapport-badges">
                            <span class="badge-type" style="background:<?= $tr['bg'] ?>;color:<?= $tr['color'] ?>;border-color:<?= $tr['border'] ?>">
                                <?= $tr['icon'] ?> <?= $tr['label'] ?>
                            </span>
                            <?php if ($has_semaine): ?>
                            <span class="badge-semaine">📍 Semaine <?= intval($r['semaine']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Méta auteur + date -->
                    <div class="rapport-meta">
                        <span>👤 <strong><?= htmlspecialchars(($r['etudiant_prenom'] ? $r['etudiant_prenom'].' ' : '') . $r['etudiant_nom']) ?></strong></span>
                        <span class="sep">|</span>
                        <span>📅 Soumis le <?= date('d/m/Y', strtotime($r['created_at'])) ?> à <?= date('H:i', strtotime($r['created_at'])) ?></span>
                        <span class="sep">|</span>
                        <span style="color:#9ca3af">Rapport n°<?= $idx + 1 ?></span>
                    </div>

                    <!-- Contenu complet -->
                    <div class="rapport-contenu-label">Contenu du rapport</div>
                    <div class="rapport-contenu">
                        <?php if ($r['contenu']): ?>
                            <?= nl2br(htmlspecialchars($r['contenu'])) ?>
                        <?php else: ?>
                            <em style="color:#9ca3af">Aucun contenu rédigé.</em>
                        <?php endif; ?>
                    </div>

                </div>
                <?php endforeach; ?>
                </div><!-- /.rapport-list -->

                <?php else: ?>
                <div style="font-size:12px;color:#9ca3af;font-style:italic;padding:4px 0">
                    📄 Aucun rapport soumis par cet étudiant
                </div>
                <?php endif; ?>
            </div>

        </div><!-- /.etu-card -->
        <?php endforeach; ?>
        </div><!-- #etuCards -->

        <script>
        function filterEtu() {
            const q = document.getElementById('searchEtu').value.toLowerCase();
            const statut = document.getElementById('filterEtuStatut').value;
            const cards = document.querySelectorAll('#etuCards .etu-card');
            let visible = 0;
            cards.forEach(card => {
                const show = (!q || card.dataset.search.includes(q)) && (!statut || card.dataset.statut === statut);
                card.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            document.getElementById('etuCount').textContent = visible + ' étudiant' + (visible > 1 ? 's' : '');
        }
        function toggleRapports(id, btn) {
            const list  = document.getElementById(id);
            const arrow = document.getElementById('arrow_' + id);
            const isOpen = list.classList.contains('open');
            list.classList.toggle('open', !isOpen);
            arrow.textContent = isOpen ? '▼' : '▲';
        }
        </script>
        <?php endif; ?>

        <!-- ════════════════ STATISTIQUES ════════════════ -->
        <?php elseif ($page === 'statistiques'): ?>

        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:22px;flex-wrap:wrap;gap:12px">
            <div>
                <h2 class="page-title" style="margin-bottom:4px">📈 Statistiques globales</h2>
                <p style="font-size:13px;color:#6b7280">Vue d'ensemble de la plateforme StageConnect</p>
            </div>
            <span style="font-size:12px;color:#9ca3af">Mis à jour le <?= date('d/m/Y à H:i') ?></span>
        </div>

        <div class="kpi-grid">
            <div class="kpi-card kpi-purple"><div class="kpi-icon">🎓</div><div class="kpi-num"><?= $nb_etudiants ?></div><div class="kpi-lbl">Étudiants inscrits</div></div>
            <div class="kpi-card kpi-blue"><div class="kpi-icon">🏢</div><div class="kpi-num"><?= $nb_entreprises ?></div><div class="kpi-lbl">Entreprises</div></div>
            <div class="kpi-card kpi-orange"><div class="kpi-icon">📋</div><div class="kpi-num"><?= $nb_offres ?></div><div class="kpi-lbl">Offres publiées</div><div class="kpi-sub"><?= $nb_offres_open ?> ouvertes</div></div>
            <div class="kpi-card kpi-teal"><div class="kpi-icon">📨</div><div class="kpi-num"><?= $nb_candidatures ?></div><div class="kpi-lbl">Candidatures</div></div>
            <div class="kpi-card kpi-green"><div class="kpi-icon">✅</div><div class="kpi-num"><?= $nb_acceptes ?></div><div class="kpi-lbl">Stages accordés</div></div>
            <div class="kpi-card kpi-purple"><div class="kpi-icon">📊</div><div class="kpi-num"><?= $taux ?>%</div><div class="kpi-lbl">Taux d'acceptation</div></div>
        </div>

        <div class="statut-row">
            <div class="statut-chip sc-attente"><div class="sc-num"><?= $nb_attente ?></div><div class="sc-lbl">⏳ En attente</div></div>
            <div class="statut-chip sc-accepte"><div class="sc-num"><?= $nb_acceptes ?></div><div class="sc-lbl">✅ Acceptées</div></div>
            <div class="statut-chip sc-refuse"><div class="sc-num"><?= $nb_refuses ?></div><div class="sc-lbl">❌ Refusées</div></div>
            <div class="statut-chip" style="border-color:#e9d5ff"><div class="sc-num" style="color:#7c3aed"><?= $nb_rapports ?></div><div class="sc-lbl">📄 Rapports reçus</div></div>
        </div>

        <div class="charts-row">
            <div class="chart-card">
                <h3>📅 Candidatures par mois</h3>
                <div class="chart-sub">Évolution sur les 12 derniers mois</div>
                <div class="chart-wrap" style="height:220px"><canvas id="chartCandMois"></canvas></div>
            </div>
            <div class="chart-card">
                <h3>🥧 Répartition statuts</h3>
                <div class="chart-sub">Candidatures reçues</div>
                <div class="chart-wrap" style="height:220px;position:relative">
                    <canvas id="chartStatuts"></canvas>
                    <div class="donut-center"><div class="donut-pct"><?= $taux ?>%</div><div class="donut-lbl">Acceptation</div></div>
                </div>
            </div>
        </div>

        <div class="charts-row">
            <div class="chart-card">
                <h3>🏷 Offres par secteur</h3>
                <div class="chart-sub">Répartition des offres publiées</div>
                <?php if (!empty($offres_par_secteur)): ?>
                <?php $max_sect = max(array_column($offres_par_secteur, 'total')) ?: 1; ?>
                <div class="prog-list">
                    <?php foreach ($offres_par_secteur as $s): ?>
                    <div>
                        <div class="prog-header">
                            <span class="prog-label"><?= htmlspecialchars($s['secteur']) ?></span>
                            <span class="prog-val"><?= $s['total'] ?> offre<?= $s['total'] > 1 ? 's' : '' ?></span>
                        </div>
                        <div class="prog-bar"><div class="prog-fill" style="width:<?= round($s['total'] / $max_sect * 100) ?>%"></div></div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?><p style="color:#9ca3af;font-size:13px;text-align:center;padding:30px 0">Aucune donnée disponible</p><?php endif; ?>
            </div>
            <div style="display:flex;flex-direction:column;gap:16px">
                <div class="chart-card" style="flex:1">
                    <h3>🏆 Top entreprises</h3>
                    <div class="chart-sub">Par nombre de candidatures reçues</div>
                    <?php if (!empty($top_entreprises)): ?>
                    <ul class="top-list">
                        <?php foreach ($top_entreprises as $i => $te): ?>
                        <li class="top-item">
                            <div class="top-rank <?= ['rank-1','rank-2','rank-3','rank-other','rank-other'][$i] ?>"><?= $i===0?'🥇':($i===1?'🥈':($i===2?'🥉':$i+1)) ?></div>
                            <div class="top-name"><?= htmlspecialchars($te['nom']) ?></div>
                            <div class="top-meta"><?= $te['nb_cand'] ?> candidature<?= $te['nb_cand'] > 1 ? 's' : '' ?></div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php else: ?><p style="color:#9ca3af;font-size:13px;text-align:center;padding:20px 0">Aucune donnée</p><?php endif; ?>
                </div>
                <div class="chart-card" style="flex:1">
                    <h3>🎓 Étudiants actifs</h3>
                    <div class="chart-sub">Par nombre de candidatures envoyées</div>
                    <?php if (!empty($top_etudiants)): ?>
                    <ul class="top-list">
                        <?php foreach ($top_etudiants as $i => $te): ?>
                        <li class="top-item">
                            <div class="top-rank <?= ['rank-1','rank-2','rank-3','rank-other','rank-other'][$i] ?>"><?= $i===0?'🥇':($i===1?'🥈':($i===2?'🥉':$i+1)) ?></div>
                            <div class="top-name"><?= htmlspecialchars($te['nom']) ?></div>
                            <div class="top-meta"><?= $te['nb_cand'] ?> candidature<?= $te['nb_cand'] > 1 ? 's' : '' ?></div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php else: ?><p style="color:#9ca3af;font-size:13px;text-align:center;padding:20px 0">Aucune donnée</p><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="chart-card">
            <h3>📋 Détail des offres</h3>
            <div class="chart-sub" style="margin-bottom:14px">Performance de chaque offre publiée</div>
            <div style="overflow-x:auto">
                <table>
                    <thead><tr><th>Titre</th><th>Entreprise</th><th>Candidatures</th><th>Acceptés</th><th>Taux</th><th>Statut</th></tr></thead>
                    <tbody>
                    <?php foreach ($offres_stats as $o):
                        $taux_offre = $o['nb_candidatures'] > 0 ? round($o['nb_acceptes'] / $o['nb_candidatures'] * 100) : 0;
                    ?>
                    <tr>
                        <td style="font-weight:600"><?= htmlspecialchars($o['titre']) ?></td>
                        <td><?= htmlspecialchars($o['entreprise']) ?></td>
                        <td><span style="font-weight:700;color:#7c3aed"><?= $o['nb_candidatures'] ?></span></td>
                        <td><span style="font-weight:700;color:#166534"><?= $o['nb_acceptes'] ?></span></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:8px">
                                <div style="flex:1;height:6px;background:#f3f4f6;border-radius:99px;min-width:60px">
                                    <div style="height:100%;width:<?= $taux_offre ?>%;background:linear-gradient(90deg,#7c3aed,#a855f7);border-radius:99px"></div>
                                </div>
                                <span style="font-size:12px;font-weight:700;color:#7c3aed;white-space:nowrap"><?= $taux_offre ?>%</span>
                            </div>
                        </td>
                        <td><span class="badge <?= $o['statut']==='ouvert'?'badge-green':'badge-gray' ?>"><?= $o['statut']==='ouvert'?'🟢 Ouvert':'⚫ Fermé' ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <script>
        new Chart(document.getElementById('chartCandMois'), {
            type: 'line',
            data: { labels: <?= json_encode($mois_labels) ?>, datasets: [{ label:'Candidatures', data: <?= json_encode($mois_cand) ?>, borderColor:'#7c3aed', backgroundColor:'rgba(124,58,237,0.08)', borderWidth:2.5, pointBackgroundColor:'#7c3aed', pointRadius:4, pointHoverRadius:6, fill:true, tension:0.4 }] },
            options: { responsive:true, maintainAspectRatio:false, plugins:{legend:{display:false}}, scales:{ x:{grid:{display:false},ticks:{font:{size:11},maxRotation:45}}, y:{beginAtZero:true,grid:{color:'#f3f4f6'},ticks:{font:{size:11},stepSize:1}} } }
        });
        new Chart(document.getElementById('chartStatuts'), {
            type: 'doughnut',
            data: { labels:['Acceptées','En attente','Refusées'], datasets:[{ data:[<?= $nb_acceptes ?>,<?= $nb_attente ?>,<?= $nb_refuses ?>], backgroundColor:['#16a34a','#d97706','#dc2626'], borderWidth:0, hoverOffset:6 }] },
            options: { responsive:true, maintainAspectRatio:false, cutout:'68%', plugins:{ legend:{ position:'bottom', labels:{font:{size:11},padding:12,boxWidth:10} } } }
        });
        </script>

        <?php endif; ?>
    </main>
</div>
</body>
</html>