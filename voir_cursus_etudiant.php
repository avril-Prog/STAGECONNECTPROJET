<?php
require_once 'db.php';
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'entreprise') {
    header("Location: connexion.php");
    exit;
}

$entreprise_id  = $_SESSION['user_id'];
$candidature_id = intval($_GET['candidature_id'] ?? 0);

if (!$candidature_id) {
    header("Location: entreprise.php");
    exit;
}

// Récupérer la candidature + vérifier qu'elle appartient à cette entreprise
$stmt = $pdo->prepare("
    SELECT c.*, 
           u.nom AS etudiant_nom, u.prenom AS etudiant_prenom, u.email AS etudiant_email, u.telephone,
           o.titre AS offre_titre, o.lieu, o.duree, o.secteur
    FROM candidatures c
    JOIN utilisateurs u ON u.id = c.etudiant_id
    JOIN offres o ON o.id = c.offre_id
    WHERE c.id = ? AND o.entreprise_id = ?
");
$stmt->execute([$candidature_id, $entreprise_id]);
$candidature = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$candidature) {
    header("Location: entreprise.php");
    exit;
}

$etudiant_id = $candidature['etudiant_id'];

// Récupérer le cursus complet de l'étudiant
$stmt_cursus = $pdo->prepare("SELECT * FROM cursus WHERE etudiant_id = ?");
$stmt_cursus->execute([$etudiant_id]);
$c = $stmt_cursus->fetch(PDO::FETCH_ASSOC) ?: [];

// Action : changer le statut de la candidature
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'changer_statut') {
        $nouveau_statut = $_POST['statut'] ?? '';
        $comment        = trim($_POST['commentaire'] ?? '');
        if (in_array($nouveau_statut, ['en_attente', 'accepte', 'refuse'])) {
            $upd = $pdo->prepare("UPDATE candidatures SET statut=?, commentaire_entreprise=? WHERE id=?");
            $upd->execute([$nouveau_statut, $comment, $candidature_id]);
            header("Location: voir_cursus_etudiant.php?candidature_id=$candidature_id&saved=1");
            exit;
        }
    }
}

$badge_statut = match($candidature['statut']) {
    'accepte' => ['label'=>'✔ Acceptée',    'class'=>'badge-green'],
    'refuse'  => ['label'=>'✗ Refusée',     'class'=>'badge-red'],
    default   => ['label'=>'⏳ En attente', 'class'=>'badge-yellow'],
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cursus de <?= htmlspecialchars($candidature['etudiant_prenom'] . ' ' . $candidature['etudiant_nom']) ?> – StageConnect</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@400;500;600&display=swap');

        :root {
            --primary:   #1e6e4f;
            --primary-lt:#f0faf5;
            --primary-md:#a7f3d0;
            --accent:    #059669;
            --dark:      #0f1f18;
            --mid:       #374151;
            --muted:     #6b7280;
            --border:    #e5e7eb;
            --bg:        #f4f7f5;
            --white:     #ffffff;
            --red:       #dc2626;
            --red-lt:    #fee2e2;
            --yellow:    #d97706;
            --yellow-lt: #fef9c3;
            --blue:      #1d4ed8;
            --blue-lt:   #dbeafe;
        }

        *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--bg);
            color: var(--dark);
            line-height: 1.5;
        }

        /* ── NAVBAR ── */
        .navbar {
            background: var(--primary);
            color: white;
            padding: 0 28px;
            display: flex; align-items: center; justify-content: space-between;
            height: 58px;
            position: sticky; top: 0; z-index: 200;
            box-shadow: 0 2px 12px rgba(0,0,0,0.15);
        }
        .navbar .brand { font-family: 'Playfair Display', serif; font-size: 20px; font-weight: 700; }
        .navbar-right { display: flex; align-items: center; gap: 12px; }
        .navbar a {
            color: white; text-decoration: none;
            background: rgba(255,255,255,0.15);
            padding: 7px 14px; border-radius: 6px;
            font-size: 13px; font-weight: 600;
            transition: background 0.2s;
        }
        .navbar a:hover { background: rgba(255,255,255,0.25); }

        /* ── WRAPPER ── */
        .wrapper {
            max-width: 960px;
            margin: 0 auto;
            padding: 28px 20px 60px;
        }

        /* ── BREADCRUMB ── */
        .breadcrumb {
            font-size: 13px; color: var(--muted);
            margin-bottom: 20px;
            display: flex; align-items: center; gap: 6px;
        }
        .breadcrumb a { color: var(--primary); text-decoration: none; font-weight: 500; }
        .breadcrumb a:hover { text-decoration: underline; }

        /* ── ALERT ── */
        .alert {
            border-radius: 10px; padding: 13px 16px;
            font-size: 14px; margin-bottom: 18px;
            display: flex; align-items: flex-start; gap: 10px;
        }
        .alert-success { background: #dcfce7; border: 1px solid var(--primary-md); color: #166534; }

        /* ── HERO CARD ── */
        .hero-card {
            background: var(--white);
            border-radius: 16px;
            border: 1px solid var(--border);
            padding: 28px;
            margin-bottom: 20px;
            display: flex; gap: 24px; align-items: flex-start;
            flex-wrap: wrap;
            box-shadow: 0 2px 12px rgba(0,0,0,0.05);
            animation: fadeUp 0.4s ease both;
        }
        .hero-avatar {
            width: 76px; height: 76px; border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            display: flex; align-items: center; justify-content: center;
            font-family: 'Playfair Display', serif;
            font-size: 28px; font-weight: 700; color: white;
            flex-shrink: 0; box-shadow: 0 4px 16px rgba(30,110,79,0.3);
        }
        .hero-info { flex: 1; }
        .hero-info h1 {
            font-family: 'Playfair Display', serif;
            font-size: 24px; font-weight: 700; margin-bottom: 4px;
        }
        .hero-info .hero-sub {
            font-size: 14px; color: var(--muted); margin-bottom: 10px;
        }
        .hero-tags { display: flex; gap: 6px; flex-wrap: wrap; }
        .hero-right { display: flex; flex-direction: column; gap: 8px; align-items: flex-end; }

        /* ── OFFRE BANNER ── */
        .offre-banner {
            background: linear-gradient(135deg, #ecfdf5, #d1fae5);
            border: 1.5px solid var(--primary-md);
            border-radius: 12px; padding: 16px 20px;
            margin-bottom: 20px;
            display: flex; justify-content: space-between; align-items: center;
            flex-wrap: wrap; gap: 12px;
            animation: fadeUp 0.4s 0.1s ease both;
        }
        .offre-banner-left h3 {
            font-size: 15px; font-weight: 700; color: var(--primary); margin-bottom: 3px;
        }
        .offre-banner-left .meta { font-size: 13px; color: var(--muted); }

        /* ── SECTION TITLE ── */
        .section-title {
            display: flex; align-items: center; gap: 10px;
            font-family: 'Playfair Display', serif;
            font-size: 17px; font-weight: 700;
            color: var(--dark); margin-bottom: 14px;
            padding-bottom: 8px;
            border-bottom: 2px solid var(--primary-md);
        }

        /* ── CURSUS GRID ── */
        .cursus-section {
            background: var(--white);
            border-radius: 14px;
            border: 1px solid var(--border);
            margin-bottom: 16px;
            overflow: hidden;
            box-shadow: 0 1px 6px rgba(0,0,0,0.04);
            animation: fadeUp 0.4s ease both;
        }
        .cursus-section:nth-child(2)  { animation-delay: 0.05s; }
        .cursus-section:nth-child(3)  { animation-delay: 0.10s; }
        .cursus-section:nth-child(4)  { animation-delay: 0.15s; }
        .cursus-section:nth-child(5)  { animation-delay: 0.20s; }
        .cursus-section:nth-child(6)  { animation-delay: 0.25s; }
        .cursus-section:nth-child(7)  { animation-delay: 0.30s; }
        .cursus-section:nth-child(8)  { animation-delay: 0.35s; }
        .cursus-section:nth-child(9)  { animation-delay: 0.40s; }

        .cs-header {
            display: flex; align-items: center; gap: 14px;
            padding: 16px 22px;
            background: #fafafa;
            border-bottom: 1px solid var(--border);
        }
        .cs-icon {
            width: 40px; height: 40px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 20px; flex-shrink: 0;
        }
        .cs-icon-green  { background: #dcfce7; }
        .cs-icon-blue   { background: #dbeafe; }
        .cs-icon-purple { background: #ede9fe; }
        .cs-icon-orange { background: #fef3c7; }
        .cs-icon-teal   { background: #ccfbf1; }

        .cs-header-text { flex: 1; }
        .cs-header-text h3 { font-size: 15px; font-weight: 700; margin-bottom: 2px; }
        .cs-header-text p  { font-size: 12px; color: var(--muted); }

        .cs-body { padding: 20px 22px; }

        .info-grid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 14px;
        }
        .info-item {}
        .info-item .label {
            font-size: 11px; font-weight: 700; letter-spacing: 0.8px;
            text-transform: uppercase; color: var(--muted);
            margin-bottom: 4px;
        }
        .info-item .value {
            font-size: 14px; font-weight: 600; color: var(--dark);
        }
        .info-item .value.empty-val { color: var(--muted); font-weight: 400; font-style: italic; }

        /* Diplôme pill */
        .diplome-pill {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 4px 12px; border-radius: 20px;
            font-size: 13px; font-weight: 700;
            background: #dcfce7; color: #166534;
        }

        /* Compétences tags */
        .skills-wrap { display: flex; flex-wrap: wrap; gap: 7px; }
        .skill-tag {
            padding: 5px 12px; border-radius: 7px;
            font-size: 13px; font-weight: 600;
            background: var(--blue-lt); color: var(--blue);
        }

        /* Langues */
        .lang-item {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 14px;
            background: #f9fafb; border-radius: 8px;
            border: 1px solid var(--border);
            margin-bottom: 8px;
        }
        .lang-item .lang-flag { font-size: 20px; }
        .lang-item .lang-name { font-size: 14px; font-weight: 600; flex: 1; }
        .lang-item .lang-level { font-size: 12px; color: var(--muted); }

        /* Formations list */
        .formations-list { list-style: none; }
        .formations-list li {
            padding: 10px 14px;
            border-left: 3px solid var(--primary-md);
            background: var(--primary-lt);
            border-radius: 0 8px 8px 0;
            font-size: 14px; color: var(--mid);
            margin-bottom: 8px;
        }

        /* Empty state */
        .empty-field {
            text-align: center; padding: 24px;
            color: var(--muted); font-size: 13px;
            font-style: italic;
        }

        /* ── DOCUMENTS ── */
        .doc-list { display: flex; flex-wrap: wrap; gap: 10px; }
        .doc-item {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 16px; border-radius: 9px;
            border: 1.5px solid var(--border); background: var(--white);
            text-decoration: none; color: var(--mid);
            font-size: 13px; font-weight: 600;
            transition: all 0.2s;
        }
        .doc-item:hover {
            border-color: var(--primary); color: var(--primary);
            background: var(--primary-lt); box-shadow: 0 2px 8px rgba(30,110,79,0.1);
        }
        .doc-item .doc-icon { font-size: 22px; }

        /* ── DECISION BOX ── */
        .decision-box {
            background: var(--white);
            border-radius: 14px;
            border: 1px solid var(--border);
            padding: 24px;
            margin-top: 24px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
        }
        .decision-box h3 {
            font-family: 'Playfair Display', serif;
            font-size: 18px; font-weight: 700; margin-bottom: 16px;
            padding-bottom: 10px; border-bottom: 2px solid var(--border);
        }
        .status-btns { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 16px; }
        .status-btn {
            flex: 1; min-width: 130px;
            padding: 13px 16px; border-radius: 10px;
            border: 2px solid transparent; cursor: pointer;
            font-size: 14px; font-weight: 700;
            transition: all 0.2s; display: flex; flex-direction: column;
            align-items: center; gap: 4px; text-align: center;
        }
        .status-btn span { font-size: 10px; font-weight: 500; opacity: 0.7; }
        .status-btn.btn-accept  { background: #dcfce7; color: #166534; border-color: #4ade80; }
        .status-btn.btn-wait    { background: var(--yellow-lt); color: #92400e; border-color: #fbbf24; }
        .status-btn.btn-refuse  { background: var(--red-lt); color: #991b1b; border-color: #f87171; }
        .status-btn.active, .status-btn:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .status-btn.btn-accept.active  { border-color: #16a34a; }
        .status-btn.btn-wait.active    { border-color: var(--yellow); }
        .status-btn.btn-refuse.active  { border-color: var(--red); }

        textarea.comment-area {
            width: 100%; padding: 11px 14px;
            border: 1.5px solid var(--border); border-radius: 8px;
            font-size: 14px; outline: none;
            font-family: 'DM Sans', sans-serif;
            resize: vertical; min-height: 80px;
            transition: border-color 0.2s;
        }
        textarea.comment-area:focus { border-color: var(--primary); }

        /* ── BADGES ── */
        .badge {
            display: inline-flex; align-items: center; gap: 4px;
            padding: 4px 11px; border-radius: 20px;
            font-size: 12px; font-weight: 700;
        }
        .badge-green  { background: #dcfce7; color: #166534; }
        .badge-yellow { background: var(--yellow-lt); color: #854d0e; }
        .badge-red    { background: var(--red-lt); color: #991b1b; }
        .badge-blue   { background: var(--blue-lt); color: var(--blue); }
        .badge-gray   { background: #f3f4f6; color: #6b7280; }

        /* ── BTNS ── */
        .btn {
            display: inline-flex; align-items: center; gap: 7px;
            padding: 10px 20px; border: none; border-radius: 8px;
            cursor: pointer; font-size: 14px; font-weight: 700;
            text-decoration: none; transition: all 0.2s;
            font-family: 'DM Sans', sans-serif;
        }
        .btn-primary { background: var(--primary); color: white; }
        .btn-primary:hover { background: #155a3e; transform: translateY(-1px); box-shadow: 0 4px 12px rgba(30,110,79,0.3); }
        .btn-outline { background: white; color: var(--primary); border: 1.5px solid var(--primary); }
        .btn-outline:hover { background: var(--primary-lt); }
        .btn-sm { padding: 7px 14px; font-size: 13px; }

        /* ── MESSAGE BOX ── */
        .message-box {
            background: #f8f9fa; border: 1px solid var(--border);
            border-radius: 10px; padding: 14px 16px;
            font-size: 14px; color: var(--mid); line-height: 1.6;
            white-space: pre-wrap;
        }

        /* ── ANIMATIONS ── */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(16px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        /* ── RESPONSIVE ── */
        @media (max-width: 640px) {
            .hero-card { flex-direction: column; }
            .hero-right { align-items: flex-start; }
            .info-grid { grid-template-columns: 1fr 1fr; }
            .status-btns { flex-direction: column; }
        }
    </style>
</head>
<body>

<!-- NAVBAR -->
<nav class="navbar">
    <span class="brand">🎓 StageConnect</span>
    <div class="navbar-right">
        <a href="entreprise.php">← Espace entreprise</a>
        <a href="logout.php">Déconnexion</a>
    </div>
</nav>

<div class="wrapper">

    <!-- BREADCRUMB -->
    <div class="breadcrumb">
        <a href="entreprise.php">Tableau de bord</a>
        <span>›</span>
        <a href="entreprise.php?page=candidatures">Candidatures</a>
        <span>›</span>
        <span><?= htmlspecialchars($candidature['etudiant_prenom'] . ' ' . $candidature['etudiant_nom']) ?></span>
    </div>

    <?php if (!empty($_GET['saved'])): ?>
    <div class="alert alert-success">
        ✅ <div><strong>Statut mis à jour avec succès !</strong></div>
    </div>
    <?php endif; ?>

    <!-- HERO ÉTUDIANT -->
    <div class="hero-card">
        <div class="hero-avatar">
            <?= mb_strtoupper(mb_substr($candidature['etudiant_prenom'] ?? '', 0, 1) . mb_substr($candidature['etudiant_nom'] ?? '', 0, 1)) ?>
        </div>
        <div class="hero-info">
            <h1><?= htmlspecialchars($candidature['etudiant_prenom'] . ' ' . $candidature['etudiant_nom']) ?></h1>
            <div class="hero-sub">
                📧 <?= htmlspecialchars($candidature['etudiant_email']) ?>
                <?php if (!empty($candidature['telephone'])): ?>
                &nbsp;·&nbsp; 📞 <?= htmlspecialchars($candidature['telephone']) ?>
                <?php endif; ?>
            </div>
            <div class="hero-tags">
                <?php if (!empty($c['filiere_master']) || !empty($c['filiere_licence'])): ?>
                <span class="badge badge-blue">
                    📚 <?= htmlspecialchars($c['filiere_master'] ?? $c['filiere_licence'] ?? '') ?>
                </span>
                <?php endif; ?>
                <?php if (!empty($c['niveau_master']) || !empty($c['niveau_licence'])): ?>
                <span class="badge badge-green">
                    🎓 <?= htmlspecialchars($c['niveau_master'] ?? $c['niveau_licence'] ?? '') ?>
                </span>
                <?php endif; ?>
                <?php if (!empty($c['etablissement_master']) || !empty($c['etablissement_licence'])): ?>
                <span class="badge badge-gray">
                    🏛 <?= htmlspecialchars($c['etablissement_master'] ?? $c['etablissement_licence'] ?? '') ?>
                </span>
                <?php endif; ?>
            </div>
        </div>
        <div class="hero-right">
            <span class="badge <?= $badge_statut['class'] ?>" style="font-size:13px;padding:6px 14px">
                <?= $badge_statut['label'] ?>
            </span>
            <?php if (!empty($candidature['cv_path'])): ?>
            <a href="<?= htmlspecialchars($candidature['cv_path']) ?>" target="_blank" class="btn btn-outline btn-sm">
                📄 Télécharger le CV
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- OFFRE CONCERNÉE -->
    <div class="offre-banner">
        <div class="offre-banner-left">
            <h3>🎯 Candidature pour : <?= htmlspecialchars($candidature['offre_titre']) ?></h3>
            <div class="meta">
                <?php if (!empty($candidature['lieu'])): ?>📍 <?= htmlspecialchars($candidature['lieu']) ?>&nbsp;&nbsp;<?php endif; ?>
                <?php if (!empty($candidature['duree'])): ?>⏱ <?= htmlspecialchars($candidature['duree']) ?>&nbsp;&nbsp;<?php endif; ?>
                <?php if (!empty($candidature['secteur'])): ?>🏷 <?= htmlspecialchars($candidature['secteur']) ?><?php endif; ?>
                &nbsp;&nbsp;📅 Postulé le <?= date('d/m/Y', strtotime($candidature['created_at'])) ?>
            </div>
        </div>
        <span class="badge <?= $badge_statut['class'] ?>"><?= $badge_statut['label'] ?></span>
    </div>

    <!-- ════════ CURSUS ACADÉMIQUE ════════ -->

    <div class="section-title" style="margin-top:10px">
        📚 Cursus Académique Complet
    </div>

    <!-- PRIMAIRE -->
    <?php if (!empty($c['ecole_primaire']) || !empty($c['diplome_primaire'])): ?>
    <div class="cursus-section">
        <div class="cs-header">
            <div class="cs-icon cs-icon-green">🏫</div>
            <div class="cs-header-text">
                <h3>Cycle Primaire</h3>
                <p>École primaire et certificat de fin d'études</p>
            </div>
            <?php if (!empty($c['diplome_primaire']) && $c['diplome_primaire'] !== 'Non obtenu'): ?>
            <span class="diplome-pill">🎖 <?= htmlspecialchars($c['diplome_primaire']) ?></span>
            <?php endif; ?>
        </div>
        <div class="cs-body">
            <div class="info-grid">
                <div class="info-item">
                    <div class="label">École</div>
                    <div class="value"><?= htmlspecialchars($c['ecole_primaire'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Période</div>
                    <div class="value"><?= htmlspecialchars($c['annee_primaire'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Diplôme</div>
                    <div class="value"><?= htmlspecialchars($c['diplome_primaire'] ?: '—') ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- COLLÈGE -->
    <?php if (!empty($c['college']) || !empty($c['diplome_college'])): ?>
    <div class="cursus-section">
        <div class="cs-header">
            <div class="cs-icon cs-icon-blue">🏫</div>
            <div class="cs-header-text">
                <h3>Cycle Collège (Moyen)</h3>
                <p>Enseignement secondaire premier cycle</p>
            </div>
            <?php if (!empty($c['diplome_college']) && $c['diplome_college'] !== 'Non obtenu'): ?>
            <span class="diplome-pill">🎖 <?= htmlspecialchars($c['diplome_college']) ?></span>
            <?php endif; ?>
        </div>
        <div class="cs-body">
            <div class="info-grid">
                <div class="info-item">
                    <div class="label">Établissement</div>
                    <div class="value"><?= htmlspecialchars($c['college'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Période</div>
                    <div class="value"><?= htmlspecialchars($c['annee_college'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Diplôme</div>
                    <div class="value"><?= htmlspecialchars($c['diplome_college'] ?: '—') ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- LYCÉE -->
    <?php if (!empty($c['lycee']) || !empty($c['serie_bac'])): ?>
    <div class="cursus-section">
        <div class="cs-header">
            <div class="cs-icon cs-icon-orange">🎒</div>
            <div class="cs-header-text">
                <h3>Cycle Lycée (Secondaire)</h3>
                <p>Baccalauréat et enseignement secondaire second cycle</p>
            </div>
            <?php if (!empty($c['mention_bac']) && $c['mention_bac'] !== 'Non obtenu'): ?>
            <span class="diplome-pill">🎓 BAC – <?= htmlspecialchars($c['mention_bac']) ?></span>
            <?php endif; ?>
        </div>
        <div class="cs-body">
            <div class="info-grid">
                <div class="info-item">
                    <div class="label">Lycée</div>
                    <div class="value"><?= htmlspecialchars($c['lycee'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Période</div>
                    <div class="value"><?= htmlspecialchars($c['annee_lycee'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Série du Bac</div>
                    <div class="value"><?= htmlspecialchars($c['serie_bac'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Mention</div>
                    <div class="value"><?= htmlspecialchars($c['mention_bac'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Année d'obtention</div>
                    <div class="value"><?= htmlspecialchars($c['annee_obtention_bac'] ?: '—') ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- LICENCE -->
    <?php if (!empty($c['etablissement_licence']) || !empty($c['filiere_licence'])): ?>
    <div class="cursus-section">
        <div class="cs-header">
            <div class="cs-icon cs-icon-teal">🎓</div>
            <div class="cs-header-text">
                <h3>Licence (Bac +3)</h3>
                <p><?= htmlspecialchars($c['filiere_licence'] ?? 'Filière non précisée') ?></p>
            </div>
            <?php if (!empty($c['niveau_licence'])): ?>
            <span class="diplome-pill">📘 <?= htmlspecialchars($c['niveau_licence']) ?></span>
            <?php endif; ?>
        </div>
        <div class="cs-body">
            <div class="info-grid">
                <div class="info-item">
                    <div class="label">Établissement</div>
                    <div class="value"><?= htmlspecialchars($c['etablissement_licence'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Filière</div>
                    <div class="value"><?= htmlspecialchars($c['filiere_licence'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Niveau actuel</div>
                    <div class="value"><?= htmlspecialchars($c['niveau_licence'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Années</div>
                    <div class="value"><?= htmlspecialchars($c['annee_licence'] ?: '—') ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- MASTER -->
    <?php if (!empty($c['etablissement_master']) || !empty($c['filiere_master'])): ?>
    <div class="cursus-section">
        <div class="cs-header">
            <div class="cs-icon cs-icon-purple">🎓</div>
            <div class="cs-header-text">
                <h3>Master (Bac +5)</h3>
                <p><?= htmlspecialchars($c['filiere_master'] ?? 'Filière non précisée') ?></p>
            </div>
            <?php if (!empty($c['niveau_master'])): ?>
            <span class="diplome-pill">📗 <?= htmlspecialchars($c['niveau_master']) ?></span>
            <?php endif; ?>
        </div>
        <div class="cs-body">
            <div class="info-grid">
                <div class="info-item">
                    <div class="label">Établissement</div>
                    <div class="value"><?= htmlspecialchars($c['etablissement_master'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Filière</div>
                    <div class="value"><?= htmlspecialchars($c['filiere_master'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Niveau actuel</div>
                    <div class="value"><?= htmlspecialchars($c['niveau_master'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Années</div>
                    <div class="value"><?= htmlspecialchars($c['annee_master'] ?: '—') ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- DOCTORAT -->
    <?php if (!empty($c['etablissement_doctorat'])): ?>
    <div class="cursus-section">
        <div class="cs-header">
            <div class="cs-icon cs-icon-purple">🏅</div>
            <div class="cs-header-text">
                <h3>Doctorat (Bac +8)</h3>
                <p><?= htmlspecialchars($c['sujet_these'] ?? 'Sujet non précisé') ?></p>
            </div>
            <span class="diplome-pill">🔬 PhD</span>
        </div>
        <div class="cs-body">
            <div class="info-grid">
                <div class="info-item">
                    <div class="label">Établissement</div>
                    <div class="value"><?= htmlspecialchars($c['etablissement_doctorat'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Sujet de thèse</div>
                    <div class="value"><?= htmlspecialchars($c['sujet_these'] ?: '—') ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Années</div>
                    <div class="value"><?= htmlspecialchars($c['annee_doctorat'] ?: '—') ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- FORMATIONS & CERTIFICATIONS -->
    <?php if (!empty($c['formations_certifications'])): ?>
    <div class="cursus-section">
        <div class="cs-header">
            <div class="cs-icon cs-icon-orange">📜</div>
            <div class="cs-header-text">
                <h3>Formations & Certifications</h3>
                <p>Formations complémentaires et certifications obtenues</p>
            </div>
        </div>
        <div class="cs-body">
            <?php
            $formations = array_filter(array_map('trim', explode("\n", $c['formations_certifications'])));
            if (!empty($formations)):
            ?>
            <ul class="formations-list">
                <?php foreach ($formations as $f): ?>
                <li>🏆 <?= htmlspecialchars($f) ?></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- COMPÉTENCES TECHNIQUES -->
    <?php if (!empty($c['competences'])): ?>
    <div class="cursus-section">
        <div class="cs-header">
            <div class="cs-icon cs-icon-blue">💡</div>
            <div class="cs-header-text">
                <h3>Compétences Techniques</h3>
                <p>Technologies, langages et outils maîtrisés</p>
            </div>
        </div>
        <div class="cs-body">
            <?php
            $skills = array_filter(array_map('trim', explode(',', $c['competences'])));
            ?>
            <div class="skills-wrap">
                <?php foreach ($skills as $skill): ?>
                <span class="skill-tag">⚡ <?= htmlspecialchars($skill) ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- LANGUES -->
    <?php if (!empty($c['langues'])): ?>
    <div class="cursus-section">
        <div class="cs-header">
            <div class="cs-icon cs-icon-green">🌍</div>
            <div class="cs-header-text">
                <h3>Langues</h3>
                <p>Langues parlées et niveaux</p>
            </div>
        </div>
        <div class="cs-body">
            <?php
            $langues = array_filter(array_map('trim', explode("\n", $c['langues'])));
            foreach ($langues as $lang):
                $parts  = explode('–', $lang, 2);
                $lname  = trim($parts[0]);
                $llevel = isset($parts[1]) ? trim($parts[1]) : '';
            ?>
            <div class="lang-item">
                <span class="lang-flag">🗣</span>
                <span class="lang-name"><?= htmlspecialchars($lname) ?></span>
                <?php if ($llevel): ?>
                <span class="lang-level"><?= htmlspecialchars($llevel) ?></span>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Si aucun cursus renseigné -->
    <?php if (empty(array_filter([
        $c['ecole_primaire'] ?? '', $c['college'] ?? '', $c['lycee'] ?? '',
        $c['etablissement_licence'] ?? '', $c['etablissement_master'] ?? '',
        $c['etablissement_doctorat'] ?? '', $c['competences'] ?? '', $c['langues'] ?? ''
    ]))): ?>
    <div class="cursus-section">
        <div class="cs-body">
            <div class="empty-field">
                📭 Cet étudiant n'a pas encore renseigné son cursus académique.
            </div>
        </div>
    </div>
    <?php endif; ?>


    <!-- ════════ DOCUMENTS & CANDIDATURE ════════ -->

    <div class="section-title" style="margin-top:28px">
        💼 Documents de candidature
    </div>

    <div class="cursus-section">
        <div class="cs-body">

            <?php if (!empty($candidature['message'])): ?>
            <div style="margin-bottom:18px">
                <div style="font-size:13px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:0.8px;margin-bottom:8px">
                    ✍️ Message de motivation
                </div>
                <div class="message-box"><?= nl2br(htmlspecialchars($candidature['message'])) ?></div>
            </div>
            <?php endif; ?>

            <div class="doc-list">
                <?php if (!empty($candidature['cv_path'])): ?>
                <a href="<?= htmlspecialchars($candidature['cv_path']) ?>" target="_blank" class="doc-item">
                    <span class="doc-icon">📄</span> CV
                </a>
                <?php endif; ?>
                <?php if (!empty($candidature['lm_path'])): ?>
                <a href="<?= htmlspecialchars($candidature['lm_path']) ?>" target="_blank" class="doc-item">
                    <span class="doc-icon">✉️</span> Lettre de motivation
                </a>
                <?php endif; ?>
                <?php if (!empty($candidature['releve_path'])): ?>
                <a href="<?= htmlspecialchars($candidature['releve_path']) ?>" target="_blank" class="doc-item">
                    <span class="doc-icon">📊</span> Relevé de notes
                </a>
                <?php endif; ?>
                <?php if (!empty($candidature['linkedin'])): ?>
                <a href="<?= htmlspecialchars($candidature['linkedin']) ?>" target="_blank" class="doc-item">
                    <span class="doc-icon">🔗</span> LinkedIn
                </a>
                <?php endif; ?>
                <?php if (!empty($candidature['github'])): ?>
                <a href="<?= htmlspecialchars($candidature['github']) ?>" target="_blank" class="doc-item">
                    <span class="doc-icon">💻</span> GitHub / Portfolio
                </a>
                <?php endif; ?>
            </div>

            <?php if (!empty($candidature['date_debut_souhaitee']) || !empty($candidature['duree_souhaitee'])): ?>
            <div style="display:flex;gap:10px;margin-top:16px;flex-wrap:wrap">
                <?php if (!empty($candidature['date_debut_souhaitee'])): ?>
                <div class="info-item">
                    <div class="label">Date de début souhaitée</div>
                    <div class="value">📅 <?= date('d/m/Y', strtotime($candidature['date_debut_souhaitee'])) ?></div>
                </div>
                <?php endif; ?>
                <?php if (!empty($candidature['duree_souhaitee'])): ?>
                <div class="info-item">
                    <div class="label">Durée souhaitée</div>
                    <div class="value">⏱ <?= htmlspecialchars($candidature['duree_souhaitee']) ?></div>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>


    <!-- ════════ DÉCISION ════════ -->

    <div class="decision-box">
        <h3>⚖️ Décision sur la candidature</h3>
        <form method="POST" id="formDecision">
            <input type="hidden" name="action" value="changer_statut">
            <input type="hidden" name="statut" id="statut-hidden" value="<?= htmlspecialchars($candidature['statut']) ?>">

            <div class="status-btns">
                <button type="button"
                    class="status-btn btn-accept <?= $candidature['statut'] === 'accepte' ? 'active' : '' ?>"
                    onclick="setStatut('accepte', this)">
                    ✅ Accepter
                    <span>Notifier l'étudiant</span>
                </button>
                <button type="button"
                    class="status-btn btn-wait <?= $candidature['statut'] === 'en_attente' ? 'active' : '' ?>"
                    onclick="setStatut('en_attente', this)">
                    ⏳ En attente
                    <span>Décision différée</span>
                </button>
                <button type="button"
                    class="status-btn btn-refuse <?= $candidature['statut'] === 'refuse' ? 'active' : '' ?>"
                    onclick="setStatut('refuse', this)">
                    ❌ Refuser
                    <span>Notifier l'étudiant</span>
                </button>
            </div>

            <div style="margin-top:16px">
                <label style="font-size:13px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:0.8px;display:block;margin-bottom:8px">
                    💬 Commentaire (optionnel)
                </label>
                <textarea class="comment-area" name="commentaire"
                    placeholder="Expliquez votre décision à l'étudiant, ou notez des remarques internes..."><?= htmlspecialchars($candidature['commentaire_entreprise'] ?? '') ?></textarea>
            </div>

            <div style="display:flex;gap:10px;margin-top:16px;justify-content:flex-end">
                <a href="entreprise.php?page=candidatures" class="btn btn-outline">← Retour</a>
                <button type="submit" class="btn btn-primary">💾 Enregistrer la décision</button>
            </div>
        </form>
    </div>

</div>

<script>
function setStatut(value, btn) {
    document.getElementById('statut-hidden').value = value;
    document.querySelectorAll('.status-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
}
</script>
</body>
</html>