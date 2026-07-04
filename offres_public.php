<?php
require_once 'db.php';

// Filtres
$search  = trim($_GET['q'] ?? '');
$secteur = trim($_GET['secteur'] ?? '');
$lieu    = trim($_GET['lieu'] ?? '');
$duree   = trim($_GET['duree'] ?? '');

$sql = "
    SELECT o.*, u.nom AS entreprise_nom
    FROM offres o
    JOIN utilisateurs u ON u.id = o.entreprise_id
    WHERE o.statut = 'ouvert'
";
$params = [];
if ($search) {
    $sql .= " AND (o.titre LIKE ? OR o.description LIKE ? OR u.nom LIKE ? OR o.secteur LIKE ?)";
    $params = array_merge($params, ["%$search%","%$search%","%$search%","%$search%"]);
}
if ($secteur) { $sql .= " AND o.secteur = ?"; $params[] = $secteur; }
if ($lieu)    { $sql .= " AND o.lieu LIKE ?"; $params[] = "%$lieu%"; }
if ($duree)   { $sql .= " AND o.duree = ?"; $params[] = $duree; }
$sql .= " ORDER BY o.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$offres = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Secteurs disponibles
$secteurs = $pdo->query("SELECT DISTINCT secteur FROM offres WHERE statut='ouvert' AND secteur IS NOT NULL AND secteur != '' ORDER BY secteur")->fetchAll(PDO::FETCH_COLUMN);

// Images par secteur
$secteur_images = [
    'Informatique' => 'https://images.unsplash.com/photo-1461749280684-dccba630e2f6?w=400&q=80',
    'Finance'      => 'https://images.unsplash.com/photo-1611974789855-9c2a0a7236a3?w=400&q=80',
    'Telecom'      => 'https://images.unsplash.com/photo-1558618666-fcd25c85cd64?w=400&q=80',
    'Sante'        => 'https://images.unsplash.com/photo-1576091160550-2173dba999ef?w=400&q=80',
    'Education'    => 'https://images.unsplash.com/photo-1580582932707-520aed937b7b?w=400&q=80',
    'Commerce'     => 'https://images.unsplash.com/photo-1556742049-0cfed4f6a45d?w=400&q=80',
    'Marketing'    => 'https://images.unsplash.com/photo-1533750349088-cd871a92f312?w=400&q=80',
    'RH'           => 'https://images.unsplash.com/photo-1521737604893-d14cc237f11d?w=400&q=80',
    'Juridique'    => 'https://images.unsplash.com/photo-1589829545856-d10d557cf95f?w=400&q=80',
    'Logistique'   => 'https://images.unsplash.com/photo-1586528116311-ad8dd3c8310d?w=400&q=80',
];
$default_image = 'https://images.unsplash.com/photo-1497366216548-37526070297c?w=400&q=80';

// Couleurs de gradient par secteur
$secteur_gradients = [
    'Informatique' => ['#667eea','#764ba2'],
    'Finance'      => ['#f093fb','#f5576c'],
    'Telecom'      => ['#4facfe','#00f2fe'],
    'Sante'        => ['#43e97b','#38f9d7'],
    'Education'    => ['#fa709a','#fee140'],
    'Commerce'     => ['#a18cd1','#fbc2eb'],
    'Marketing'    => ['#fccb90','#d57eeb'],
    'RH'           => ['#a1c4fd','#c2e9fb'],
    'default'      => ['#3b82f6','#06b6d4'],
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Offres de stage — StageConnect</title>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #0a0f1e;
            --bg2: #0d1428;
            --card: #111827;
            --accent: #3b82f6;
            --accent2: #06b6d4;
            --green: #10b981;
            --text: #f1f5f9;
            --muted: #94a3b8;
            --border: rgba(59,130,246,0.15);
            --glow: rgba(59,130,246,0.35);
        }
        * { margin:0; padding:0; box-sizing:border-box; }
        html { scroll-behavior:smooth; }
        body { font-family:'DM Sans',sans-serif; background:var(--bg); color:var(--text); min-height:100vh; }

        /* ── NAVBAR ── */
        nav {
            position:sticky; top:0; z-index:100;
            display:flex; align-items:center; justify-content:space-between;
            padding:1rem 2.5rem;
            background:rgba(10,15,30,0.97);
            border-bottom:1px solid var(--border);
            backdrop-filter:blur(14px);
        }
        .nav-logo {
            display:flex; align-items:center; gap:0.6rem;
            font-family:'Syne',sans-serif; font-weight:800; font-size:1.2rem;
            text-decoration:none; color:var(--text);
        }
        .nav-logo img { width:36px; height:36px; object-fit:contain; }
        .nav-logo span { color:var(--accent2); }
        .nav-right { display:flex; gap:0.8rem; align-items:center; }
        .btn {
            padding:0.5rem 1.2rem; border-radius:8px;
            font-family:'DM Sans',sans-serif; font-size:0.88rem; font-weight:500;
            cursor:pointer; border:none; text-decoration:none; transition:all 0.2s;
        }
        .btn-ghost { background:transparent; color:var(--muted); border:1px solid var(--border); }
        .btn-ghost:hover { color:var(--text); border-color:rgba(59,130,246,0.4); }
        .btn-primary { background:linear-gradient(135deg,var(--accent),var(--accent2)); color:#fff; box-shadow:0 0 16px var(--glow); }
        .btn-primary:hover { transform:translateY(-1px); box-shadow:0 0 28px var(--glow); }

        /* ── HERO HEADER ── */
        .page-hero {
            background:linear-gradient(135deg, rgba(59,130,246,0.15) 0%, rgba(6,182,212,0.08) 50%, transparent 100%);
            border-bottom:1px solid var(--border);
            padding:3.5rem 2.5rem 2.5rem;
            text-align:center;
            position:relative; overflow:hidden;
        }
        .page-hero::before {
            content:''; position:absolute; inset:0;
            background-image: linear-gradient(rgba(59,130,246,0.04) 1px,transparent 1px), linear-gradient(90deg,rgba(59,130,246,0.04) 1px,transparent 1px);
            background-size:48px 48px;
        }
        .page-hero h1 {
            font-family:'Syne',sans-serif; font-size:clamp(1.8rem,4vw,3rem); font-weight:800;
            letter-spacing:-1px; margin-bottom:0.6rem; position:relative;
        }
        .page-hero h1 span {
            background:linear-gradient(90deg,var(--accent),var(--accent2));
            -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text;
        }
        .page-hero p { color:var(--muted); font-size:1rem; position:relative; }
        .count-badge {
            display:inline-flex; align-items:center; gap:0.4rem;
            background:rgba(16,185,129,0.15); border:1px solid rgba(16,185,129,0.3);
            color:#10b981; font-size:0.8rem; font-weight:600;
            padding:0.3rem 0.9rem; border-radius:100px; margin-top:0.8rem;
            position:relative;
        }
        .count-badge::before {
            content:''; width:6px; height:6px; background:#10b981;
            border-radius:50%; animation:pulse 2s infinite;
        }
        @keyframes pulse { 0%,100%{opacity:1;transform:scale(1)} 50%{opacity:.4;transform:scale(1.5)} }

        /* ── FILTRES ── */
        .filters-bar {
            background:var(--bg2); border-bottom:1px solid var(--border);
            padding:1.2rem 2.5rem;
            position:sticky; top:66px; z-index:90;
        }
        .filters-inner {
            max-width:1200px; margin:0 auto;
            display:flex; gap:0.8rem; flex-wrap:wrap; align-items:center;
        }
        .filter-input {
            flex:2; min-width:200px;
            padding:0.6rem 1rem;
            background:var(--card); border:1px solid var(--border);
            border-radius:8px; color:var(--text); font-family:'DM Sans',sans-serif;
            font-size:0.88rem; outline:none; transition:border-color 0.2s;
        }
        .filter-input:focus { border-color:var(--accent); }
        .filter-input::placeholder { color:var(--muted); }
        .filter-select {
            flex:1; min-width:140px;
            padding:0.6rem 0.9rem;
            background:var(--card); border:1px solid var(--border);
            border-radius:8px; color:var(--text); font-family:'DM Sans',sans-serif;
            font-size:0.88rem; outline:none; cursor:pointer;
        }
        .filter-select option { background:var(--card); }
        .filter-btn {
            padding:0.6rem 1.4rem; background:linear-gradient(135deg,var(--accent),var(--accent2));
            color:#fff; border:none; border-radius:8px; cursor:pointer;
            font-family:'DM Sans',sans-serif; font-size:0.88rem; font-weight:600;
            white-space:nowrap; transition:all 0.2s;
        }
        .filter-btn:hover { transform:translateY(-1px); box-shadow:0 4px 16px var(--glow); }
        .reset-btn {
            padding:0.6rem 1rem; background:transparent; color:var(--muted);
            border:1px solid var(--border); border-radius:8px; cursor:pointer;
            font-family:'DM Sans',sans-serif; font-size:0.88rem; text-decoration:none;
            transition:all 0.2s; white-space:nowrap;
        }
        .reset-btn:hover { color:var(--text); border-color:rgba(59,130,246,0.4); }

        /* ── GRILLE OFFRES ── */
        .offers-container {
            max-width:1200px; margin:0 auto;
            padding:2.5rem 2rem;
        }
        .offers-grid {
            display:grid;
            grid-template-columns:repeat(auto-fill, minmax(340px, 1fr));
            gap:1.5rem;
        }

        /* ── AFFICHE OFFRE ── */
        .offre-affiche {
            background:var(--card);
            border:1px solid var(--border);
            border-radius:20px;
            overflow:hidden;
            transition:transform 0.3s, box-shadow 0.3s, border-color 0.3s;
            animation:fadeUp 0.5s ease both;
            display:flex; flex-direction:column;
        }
        .offre-affiche:hover {
            transform:translateY(-6px);
            box-shadow:0 20px 50px rgba(0,0,0,0.4), 0 0 0 1px rgba(59,130,246,0.2);
            border-color:rgba(59,130,246,0.3);
        }

        /* Image visuelle de l'offre */
        .offre-img {
            position:relative; height:190px; overflow:hidden;
        }
        .offre-img img {
            width:100%; height:100%; object-fit:cover;
            transition:transform 0.5s ease;
            border-radius:0; display:block;
        }
        .offre-affiche:hover .offre-img img { transform:scale(1.06); }
        .offre-img-overlay {
            position:absolute; inset:0;
            background:linear-gradient(to bottom, rgba(0,0,0,0.1) 0%, rgba(0,0,0,0.65) 100%);
        }
        /* Badge secteur sur l'image */
        .offre-img-badge {
            position:absolute; top:12px; left:12px;
            background:rgba(0,0,0,0.55); backdrop-filter:blur(8px);
            border:1px solid rgba(255,255,255,0.15);
            color:#fff; font-size:0.75rem; font-weight:600;
            padding:0.3rem 0.8rem; border-radius:100px;
        }
        /* Badge "Nouveau" si < 7 jours */
        .badge-new {
            position:absolute; top:12px; right:12px;
            background:linear-gradient(135deg,#10b981,#06b6d4);
            color:#fff; font-size:0.7rem; font-weight:700;
            padding:0.25rem 0.7rem; border-radius:100px;
            text-transform:uppercase; letter-spacing:0.5px;
        }
        /* Nom entreprise sur l'image en bas */
        .offre-img-company {
            position:absolute; bottom:12px; left:12px; right:12px;
            display:flex; align-items:center; gap:8px;
        }
        .company-avatar {
            width:34px; height:34px; border-radius:10px;
            display:flex; align-items:center; justify-content:center;
            font-size:1rem; font-weight:800; color:#fff; flex-shrink:0;
            border:2px solid rgba(255,255,255,0.2);
        }
        .company-name {
            font-size:0.88rem; font-weight:700; color:#fff;
            text-shadow:0 1px 4px rgba(0,0,0,0.5);
        }

        /* Corps de la carte */
        .offre-body {
            padding:1.4rem 1.5rem; flex:1; display:flex; flex-direction:column; gap:0.8rem;
        }
        .offre-titre {
            font-family:'Syne',sans-serif; font-size:1.1rem; font-weight:700;
            color:var(--text); line-height:1.3;
        }
        .offre-infos {
            display:flex; flex-wrap:wrap; gap:0.5rem;
        }
        .info-chip {
            display:inline-flex; align-items:center; gap:0.3rem;
            background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.08);
            color:var(--muted); font-size:0.78rem; font-weight:500;
            padding:0.3rem 0.75rem; border-radius:6px;
        }
        .info-chip.accent { background:rgba(59,130,246,0.12); border-color:rgba(59,130,246,0.2); color:#93c5fd; }
        .info-chip.green  { background:rgba(16,185,129,0.1); border-color:rgba(16,185,129,0.2); color:#6ee7b7; }

        .offre-desc {
            font-size:0.85rem; color:var(--muted); line-height:1.65;
            display:-webkit-box; -webkit-line-clamp:3; -webkit-box-orient:vertical; overflow:hidden;
        }

        /* Pied de la carte */
        .offre-footer {
            padding:1rem 1.5rem;
            border-top:1px solid var(--border);
            display:flex; align-items:center; justify-content:space-between; gap:0.8rem;
        }
        .offre-date { font-size:0.75rem; color:var(--muted); }
        .btn-postuler {
            display:inline-flex; align-items:center; gap:0.4rem;
            padding:0.55rem 1.2rem;
            background:linear-gradient(135deg,var(--accent),var(--accent2));
            color:#fff; border-radius:8px; font-size:0.85rem; font-weight:600;
            text-decoration:none; transition:all 0.2s;
            box-shadow:0 4px 14px rgba(59,130,246,0.3);
            white-space:nowrap;
        }
        .btn-postuler:hover { transform:translateY(-1px); box-shadow:0 6px 20px rgba(59,130,246,0.5); }

        /* ── VIDE ── */
        .empty-state {
            text-align:center; padding:5rem 2rem; grid-column:1/-1;
        }
        .empty-icon { font-size:3.5rem; margin-bottom:1rem; }
        .empty-state h3 { font-family:'Syne',sans-serif; font-size:1.4rem; font-weight:700; margin-bottom:0.5rem; }
        .empty-state p { color:var(--muted); font-size:0.95rem; }

        /* ── RÉSULTATS ── */
        .results-info {
            font-size:0.88rem; color:var(--muted);
            margin-bottom:1.5rem;
            display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:0.5rem;
        }
        .results-info strong { color:var(--text); }

        /* ── BANNIÈRE CONNEXION ── */
        .login-banner {
            background:linear-gradient(135deg, rgba(59,130,246,0.12), rgba(6,182,212,0.08));
            border:1px solid rgba(59,130,246,0.2);
            border-radius:16px; padding:1.5rem 2rem;
            display:flex; align-items:center; justify-content:space-between;
            gap:1rem; flex-wrap:wrap; margin-bottom:2rem;
        }
        .login-banner-left h3 { font-family:'Syne',sans-serif; font-size:1rem; font-weight:700; margin-bottom:0.2rem; }
        .login-banner-left p { font-size:0.85rem; color:var(--muted); }
        .login-banner-btns { display:flex; gap:0.6rem; flex-wrap:wrap; }

        @keyframes fadeUp { from{opacity:0;transform:translateY(20px)} to{opacity:1;transform:translateY(0)} }

        @media(max-width:640px) {
            nav { padding:0.8rem 1.2rem; }
            .page-hero { padding:2.5rem 1.2rem 1.8rem; }
            .filters-bar { padding:1rem 1.2rem; top:58px; }
            .offers-container { padding:1.5rem 1rem; }
            .offers-grid { grid-template-columns:1fr; }
        }
    </style>
</head>
<body>

<!-- NAVBAR -->
<nav>
    <a href="index.html" class="nav-logo">
        <img src="logosc .png" alt="logo" onerror="this.style.display='none'">
        Stage<span>Connect</span>
    </a>
    <div class="nav-right">
        <a href="connexion.php" class="btn btn-ghost">Connexion</a>
        <a href="inscription.php" class="btn btn-primary">S'inscrire</a>
    </div>
</nav>

<!-- HERO HEADER -->
<div class="page-hero">
    <h1>Offres de <span>Stage</span> disponibles</h1>
    <p>Trouvez le stage qui correspond à votre profil parmi nos offres en cours</p>
    <div class="count-badge">
        <?= count($offres) ?> offre<?= count($offres) > 1 ? 's' : '' ?> ouverte<?= count($offres) > 1 ? 's' : '' ?> en ce moment
    </div>
</div>

<!-- FILTRES -->
<div class="filters-bar">
    <form method="GET" action="">
        <div class="filters-inner">
            <input type="text" name="q" class="filter-input"
                   placeholder="🔍 Titre, entreprise, mot-clé..."
                   value="<?= htmlspecialchars($search) ?>">
            <select name="secteur" class="filter-select">
                <option value="">Tous les secteurs</option>
                <?php foreach ($secteurs as $s): ?>
                <option value="<?= htmlspecialchars($s) ?>" <?= $secteur===$s?'selected':'' ?>>
                    <?= htmlspecialchars($s) ?>
                </option>
                <?php endforeach; ?>
            </select>
            <select name="duree" class="filter-select">
                <option value="">Toutes durées</option>
                <?php foreach (['1 mois','2 mois','3 mois','4 mois','6 mois','12 mois'] as $d): ?>
                <option value="<?= $d ?>" <?= $duree===$d?'selected':'' ?>><?= $d ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="lieu" class="filter-input" style="flex:1;min-width:130px"
                   placeholder="📍 Lieu..." value="<?= htmlspecialchars($lieu) ?>">
            <button type="submit" class="filter-btn">Filtrer</button>
            <?php if ($search || $secteur || $lieu || $duree): ?>
            <a href="offres_public.php" class="reset-btn">✕ Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- CONTENU PRINCIPAL -->
<div class="offers-container">

    <!-- Bannière connexion -->
    <div class="login-banner">
        <div class="login-banner-left">
            <h3>🚀 Postulez dès maintenant !</h3>
            <p>Créez un compte gratuit pour postuler, suivre vos candidatures et soumettre vos documents.</p>
        </div>
        <div class="login-banner-btns">
            <a href="connexion.php" class="btn btn-ghost">Se connecter</a>
            <a href="inscription.php" class="btn btn-primary">Créer un compte</a>
        </div>
    </div>

    <!-- Info résultats -->
    <?php if ($search || $secteur || $lieu || $duree): ?>
    <div class="results-info">
        <span><strong><?= count($offres) ?></strong> résultat<?= count($offres) > 1 ? 's' : '' ?> trouvé<?= count($offres) > 1 ? 's' : '' ?></span>
        
    </div>
    <?php endif; ?>

    <!-- Grille des offres -->
    <div class="offers-grid">
        <?php if (empty($offres)): ?>
        <div class="empty-state">
            <div class="empty-icon">📭</div>
            <h3>Aucune offre trouvée</h3>
            <p>Essayez de modifier vos critères de recherche.</p>
        </div>
        <?php endif; ?>

        <?php
        $avatar_colors = ['#6366f1','#3b82f6','#06b6d4','#10b981','#f59e0b','#ef4444','#8b5cf6','#ec4899'];
        foreach ($offres as $idx => $o):
            $s_key = $o['secteur'] ?? 'default';
            $img   = $secteur_images[$s_key] ?? $default_image;
            $grad  = $secteur_gradients[$s_key] ?? $secteur_gradients['default'];
            $av_color = $avatar_colors[$idx % count($avatar_colors)];
            $ini   = mb_strtoupper(mb_substr($o['entreprise_nom'], 0, 1));
            $is_new = (time() - strtotime($o['created_at'])) < (7 * 86400);
            $delay = ($idx % 6) * 0.07;
        ?>
        <div class="offre-affiche" style="animation-delay:<?= $delay ?>s">

            <!-- Image visuelle -->
            <div class="offre-img">
                <img src="<?= $img ?>" alt="<?= htmlspecialchars($o['secteur'] ?? 'Stage') ?>"
                     onerror="this.src='https://images.unsplash.com/photo-1497366216548-37526070297c?w=400&q=80'">
                <div class="offre-img-overlay"></div>

                <?php if (!empty($o['secteur'])): ?>
                <div class="offre-img-badge">🏷 <?= htmlspecialchars($o['secteur']) ?></div>
                <?php endif; ?>

                <?php if ($is_new): ?>
                <div class="badge-new">✨ Nouveau</div>
                <?php endif; ?>

                <div class="offre-img-company">
                    <div class="company-avatar" style="background:linear-gradient(135deg,<?= $grad[0] ?>,<?= $grad[1] ?>)">
                        <?= $ini ?>
                    </div>
                    <div class="company-name"><?= htmlspecialchars($o['entreprise_nom']) ?></div>
                </div>
            </div>

            <!-- Corps -->
            <div class="offre-body">
                <div class="offre-titre"><?= htmlspecialchars($o['titre']) ?></div>

                <div class="offre-infos">
                    <?php if (!empty($o['lieu'])): ?>
                    <span class="info-chip">📍 <?= htmlspecialchars($o['lieu']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($o['duree'])): ?>
                    <span class="info-chip accent">⏱ <?= htmlspecialchars($o['duree']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($o['remuneration'])): ?>
                    <span class="info-chip green">💰 <?= htmlspecialchars($o['remuneration']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($o['niveau_etudes'])): ?>
                    <span class="info-chip">🎓 <?= htmlspecialchars($o['niveau_etudes']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($o['remote']) && $o['remote'] !== 'Non'): ?>
                    <span class="info-chip green">🌐 <?= htmlspecialchars($o['remote']) ?></span>
                    <?php endif; ?>
                </div>

                <?php if (!empty($o['description'])): ?>
                <p class="offre-desc"><?= htmlspecialchars($o['description']) ?></p>
                <?php endif; ?>
            </div>

            <!-- Pied -->
            <div class="offre-footer">
                <div class="offre-date">
                    📅 Publiée le <?= date('d/m/Y', strtotime($o['created_at'])) ?>
                </div>
                <a href="connexion.php?redirect=postuler&offre=<?= $o['id'] ?>" class="btn-postuler">
                    Postuler →
                </a>
            </div>

        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- FOOTER -->
<footer style="background:var(--bg2);border-top:1px solid var(--border);padding:1.8rem 2.5rem;text-align:center">
    <p style="font-family:'Syne',sans-serif;font-size:1rem;font-weight:800;margin-bottom:0.4rem">
        Stage<span style="color:var(--accent2)">Connect</span>
    </p>
    <p style="color:var(--muted);font-size:0.78rem">© 2025/2026 StageConnect — Plateforme de gestion des stages académiques</p>
</footer>

</body>
</html>