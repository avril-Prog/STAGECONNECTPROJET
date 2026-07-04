<?php
// Fichier : entreprise.php
require_once 'db.php';
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'entreprise') {
    header("Location: connexion.php");
    exit;
}

$user_id  = $_SESSION['user_id'];
$user_nom = $_SESSION['user_nom'];
$page     = $_GET['page'] ?? 'offres';

// ─── HELPER : construire une URL publique depuis un chemin relatif ─────────
function buildDocUrl(string $chemin): string {
    $chemin = trim(str_replace('\\', '/', $chemin));
    // Si déjà une URL complète, on retourne tel quel
    if (str_starts_with($chemin, 'http://') || str_starts_with($chemin, 'https://')) {
        return $chemin;
    }
    // Supprimer les slashes en tête
    $chemin = ltrim($chemin, '/');
    // Construire l'URL absolue
    $protocol   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host       = $_SERVER['HTTP_HOST'];
    $script_dir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
    return $protocol . '://' . $host . $script_dir . '/' . $chemin;
}

// ─── ACTIONS POST ─────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if ($_POST['action'] === 'publier_offre') {
        $titre         = trim($_POST['titre'] ?? '');
        $description   = trim($_POST['description'] ?? '');
        $missions      = trim($_POST['missions'] ?? '');
        $lieu          = trim($_POST['lieu'] ?? '');
        $duree         = trim($_POST['duree'] ?? '');
        $date_debut    = $_POST['date_debut'] ?? null;
        $remote        = trim($_POST['remote'] ?? 'Non');
        $remuneration  = trim($_POST['remuneration'] ?? '');
        $niveau_etudes = trim($_POST['niveau_etudes'] ?? '');
        $formation     = trim($_POST['formation'] ?? '');
        $competences   = trim($_POST['competences'] ?? '');
        $langues       = trim($_POST['langues'] ?? '');
        $avantages     = trim($_POST['avantages'] ?? '');
        $contact       = trim($_POST['contact'] ?? '');
        $nb_postes     = intval($_POST['nb_postes'] ?? 1);
        $secteur       = trim($_POST['secteur'] ?? '');
        $description_complete = $description . ($missions ? "\n\nMissions :\n" . $missions : '');
        if ($titre) {
            $ins = $pdo->prepare("INSERT INTO offres (entreprise_id,titre,description,lieu,duree,date_debut,remote,remuneration,niveau_etudes,formation_requise,competences,langues,avantages,contact_rh,nb_postes,secteur) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $ins->execute([$user_id,$titre,$description_complete,$lieu,$duree,$date_debut?:null,$remote,$remuneration,$niveau_etudes,$formation,$competences,$langues,$avantages,$contact,$nb_postes,$secteur]);
        }
        header("Location: entreprise.php?page=offres"); exit;
    }

    if ($_POST['action'] === 'changer_statut') {
        $cand_id = intval($_POST['candidature_id']);
        $statut  = $_POST['statut'];
        if (in_array($statut, ['accepte','refuse','en_attente'])) {
            $pdo->prepare("UPDATE candidatures SET statut=? WHERE id=?")->execute([$statut, $cand_id]);
        }
        header("Location: entreprise.php?page=candidats"); exit;
    }

    if ($_POST['action'] === 'envoyer_message') {
        $dest_id = intval($_POST['destinataire_id']);
        $contenu = trim($_POST['contenu']);
        if ($contenu && $dest_id) {
            $pdo->prepare("INSERT INTO messages (expediteur_id,destinataire_id,contenu) VALUES (?,?,?)")->execute([$user_id,$dest_id,$contenu]);
        }
        header("Location: entreprise.php?page=stagiaires"); exit;
    }

    if ($_POST['action'] === 'fermer_offre') {
        $offre_id = intval($_POST['offre_id']);
        $pdo->prepare("UPDATE offres SET statut='ferme' WHERE id=? AND entreprise_id=?")->execute([$offre_id,$user_id]);
        header("Location: entreprise.php?page=offres"); exit;
    }

    if ($_POST['action'] === 'evaluer_stagiaire') {
        $cand_id         = intval($_POST['candidature_id']);
        $etu_id          = intval($_POST['etudiant_id']);
        $appreciations   = ['Insuffisant','Passable','Bien','Très Bien','Excellent'];
        $recommandations = ['Oui, fortement','Oui, avec réserves','Non'];
        $ponctualite    = in_array($_POST['ponctualite']??'',$appreciations)      ? $_POST['ponctualite']      : null;
        $assiduite      = in_array($_POST['assiduite']??'',$appreciations)        ? $_POST['assiduite']        : null;
        $comportement   = in_array($_POST['comportement']??'',$appreciations)     ? $_POST['comportement']     : null;
        $competences_ev = in_array($_POST['competences_eval']??'',$appreciations) ? $_POST['competences_eval'] : null;
        $initiative     = in_array($_POST['initiative']??'',$appreciations)       ? $_POST['initiative']       : null;
        $note_generale  = in_array($_POST['note_generale']??'',$appreciations)    ? $_POST['note_generale']    : null;
        $commentaire    = trim($_POST['commentaire'] ?? '');
        $recommandation = in_array($_POST['recommandation']??'',$recommandations) ? $_POST['recommandation']   : null;
        $stmt = $pdo->prepare("INSERT INTO evaluations (candidature_id,entreprise_id,etudiant_id,ponctualite,assiduite,comportement,competences_eval,initiative,note_generale,commentaire,recommandation) VALUES (?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE ponctualite=VALUES(ponctualite),assiduite=VALUES(assiduite),comportement=VALUES(comportement),competences_eval=VALUES(competences_eval),initiative=VALUES(initiative),note_generale=VALUES(note_generale),commentaire=VALUES(commentaire),recommandation=VALUES(recommandation),updated_at=CURRENT_TIMESTAMP");
        $stmt->execute([$cand_id,$user_id,$etu_id,$ponctualite,$assiduite,$comportement,$competences_ev,$initiative,$note_generale,$commentaire,$recommandation]);
        header("Location: entreprise.php?page=cursus&saved=".$cand_id); exit;
    }
}

// ─── DONNÉES ─────────────────────────────────────────────────────────────────

$offres_stmt = $pdo->prepare("SELECT * FROM offres WHERE entreprise_id=? ORDER BY created_at DESC");
$offres_stmt->execute([$user_id]);
$offres = $offres_stmt->fetchAll(PDO::FETCH_ASSOC);

$cand_stmt = $pdo->prepare("
    SELECT
        c.id, c.etudiant_id, c.offre_id, c.statut, c.message, c.created_at,
        c.cv_path, c.lm_path, c.releve_path,
        o.titre AS offre_titre, o.lieu AS offre_lieu, o.duree AS offre_duree,
        u.id AS etudiant_user_id, u.nom AS etudiant_nom, u.prenom AS etudiant_prenom,
        u.email AS etudiant_email, u.telephone AS etudiant_telephone,
        cur.ecole_primaire, cur.annee_primaire, cur.diplome_primaire,
        cur.college, cur.annee_college, cur.diplome_college,
        cur.lycee, cur.annee_lycee, cur.serie_bac, cur.mention_bac, cur.annee_obtention_bac,
        cur.etablissement_licence, cur.filiere_licence, cur.niveau_licence, cur.annee_licence,
        cur.etablissement_master, cur.filiere_master, cur.niveau_master, cur.annee_master,
        cur.etablissement_doctorat, cur.sujet_these, cur.annee_doctorat,
        cur.formations_certifications,
        cur.competences AS cursus_competences,
        cur.langues AS cursus_langues,
        cur.cv_pdf_path,
        cur.releve_licence_path, cur.releve_master_path, cur.releve_doctorat_path,
        cur.cv_pdf_updated_at, cur.releve_updated_at
    FROM candidatures c
    JOIN offres o       ON o.id = c.offre_id
    JOIN utilisateurs u ON u.id = c.etudiant_id
    LEFT JOIN cursus cur ON cur.etudiant_id = c.etudiant_id
    WHERE o.entreprise_id = ?
    ORDER BY c.created_at DESC
");
$cand_stmt->execute([$user_id]);
$candidatures = $cand_stmt->fetchAll(PDO::FETCH_ASSOC);

$docs_stmt = $pdo->prepare("
    SELECT * FROM documents_bibliotheque
    WHERE etudiant_id = ?
    ORDER BY type_doc, created_at DESC
");

function getMoyennesEtudiant(PDO $pdo, int $etu_id): array {
    $moyennes = [];
    foreach (['licence','master','doctorat'] as $cycle) {
        $s = $pdo->prepare("SELECT note, credit FROM notes_etudiant WHERE etudiant_id=? AND cycle=? AND note IS NOT NULL AND credit>0");
        $s->execute([$etu_id, $cycle]);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        $pts = 0; $cr = 0;
        foreach ($rows as $r) { $pts += $r['note'] * $r['credit']; $cr += $r['credit']; }
        if ($cr > 0) $moyennes[$cycle] = ['moy' => round($pts/$cr, 2), 'credits' => $cr, 'nb_ue' => count($rows)];
    }
    return $moyennes;
}

$messages_stmt = $pdo->prepare("SELECT m.*, u.nom AS expediteur_nom FROM messages m JOIN utilisateurs u ON u.id=m.expediteur_id WHERE m.destinataire_id=? ORDER BY m.created_at DESC");
$messages_stmt->execute([$user_id]);
$messages = $messages_stmt->fetchAll(PDO::FETCH_ASSOC);

$stagiaires_stmt = $pdo->prepare("SELECT u.id AS etudiant_id,u.nom,u.email,c.competences,c.etablissement_licence AS etablissement,c.filiere_licence AS formation,o.titre AS offre FROM candidatures ca JOIN utilisateurs u ON u.id=ca.etudiant_id JOIN offres o ON o.id=ca.offre_id LEFT JOIN cursus c ON c.etudiant_id=u.id WHERE o.entreprise_id=? AND ca.statut='accepte'");
$stagiaires_stmt->execute([$user_id]);
$stagiaires = $stagiaires_stmt->fetchAll(PDO::FETCH_ASSOC);

$cursus_cand_stmt = $pdo->prepare("SELECT c.id AS candidature_id,c.statut,c.created_at,u.id AS etudiant_id,u.nom AS etudiant_nom,u.prenom AS etudiant_prenom,u.email AS etudiant_email,u.telephone,o.titre AS offre_titre,o.lieu,o.duree,o.secteur,cur.etablissement_licence,cur.filiere_licence,cur.niveau_licence,cur.etablissement_master,cur.filiere_master,cur.niveau_master,cur.competences,cur.langues,cur.formations_certifications,cur.lycee,cur.mention_bac,cur.serie_bac FROM candidatures c JOIN offres o ON o.id=c.offre_id JOIN utilisateurs u ON u.id=c.etudiant_id LEFT JOIN cursus cur ON cur.etudiant_id=c.etudiant_id WHERE o.entreprise_id=? ORDER BY c.created_at DESC");
$cursus_cand_stmt->execute([$user_id]);
$cursus_candidatures = $cursus_cand_stmt->fetchAll(PDO::FETCH_ASSOC);

function mentionFromMoy(?float $m): array {
    if ($m===null) return ['—','#6b7280','#f3f4f6'];
    if ($m>=16) return ['Très Bien','#166534','#dcfce7'];
    if ($m>=14) return ['Bien','#1d4ed8','#dbeafe'];
    if ($m>=12) return ['Assez Bien','#1a4ba0','#eff6ff'];
    if ($m>=10) return ['Passable','#854d0e','#fef9c3'];
    return ['Insuffisant','#991b1b','#fee2e2'];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Espace Entreprise – StageConnect</title>
    <style>
        *{margin:0;padding:0;box-sizing:border-box;}
        body{font-family:'Segoe UI',sans-serif;background:url('imageentreprise.jpeg') no-repeat center center fixed;background-size:cover;color:#111827;}
        .navbar{background:#1a4ba0;color:white;padding:0 28px;display:flex;align-items:center;justify-content:space-between;height:58px;position:sticky;top:0;z-index:100;box-shadow:0 2px 8px rgba(0,0,0,.15);}
        .navbar .brand{font-size:20px;font-weight:700;}
        .navbar a.logout{color:white;text-decoration:none;background:rgba(255,255,255,.15);padding:6px 14px;border-radius:6px;font-size:13px;margin-left:16px;}
        .layout{display:flex;min-height:calc(100vh - 58px);}
        .sidebar{width:220px;background:white;border-right:1px solid #e5e7eb;padding:24px 0;flex-shrink:0;}
        .sidebar a{display:flex;align-items:center;gap:10px;padding:12px 24px;text-decoration:none;color:#4b5563;font-size:14px;font-weight:500;border-left:3px solid transparent;transition:all .15s;}
        .sidebar a:hover{background:#f9fafb;color:#1a4ba0;}
        .sidebar a.active{background:#eff6ff;color:#1a4ba0;border-left-color:#1a4ba0;font-weight:600;}
        .content{flex:1;padding:28px;max-width:960px;}
        .page-title{font-size:22px;font-weight:700;margin-bottom:20px;}
        .card{background:white;border-radius:12px;border:1px solid #e5e7eb;padding:20px 22px;margin-bottom:16px;}
        .badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:600;}
        .badge-green{background:#dcfce7;color:#166534;}
        .badge-yellow{background:#fef9c3;color:#854d0e;}
        .badge-red{background:#fee2e2;color:#991b1b;}
        .badge-gray{background:#f3f4f6;color:#6b7280;}
        .badge-blue{background:#dbeafe;color:#1d4ed8;}
        .btn{padding:8px 18px;border:none;border-radius:6px;cursor:pointer;font-size:14px;font-weight:600;text-decoration:none;display:inline-flex;align-items:center;gap:6px;}
        .btn-primary{background:#1a4ba0;color:white;}
        .btn-primary:hover{background:#163d84;}
        .btn-danger{background:#fee2e2;color:#991b1b;}
        .btn-sm{padding:5px 12px;font-size:13px;}
        form label{display:block;font-size:13px;font-weight:600;color:#374151;margin-bottom:5px;margin-top:14px;}
        form input,form textarea,form select{width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:7px;font-size:14px;outline:none;}
        form input:focus,form textarea:focus,form select:focus{border-color:#1a4ba0;}
        textarea{min-height:90px;resize:vertical;}
        .empty{text-align:center;color:#9ca3af;padding:40px 0;font-size:15px;}
        .grid-2{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
        table{width:100%;border-collapse:collapse;font-size:14px;}
        th{text-align:left;font-weight:600;padding:10px 12px;background:#f9fafb;border-bottom:1px solid #e5e7eb;}
        td{padding:10px 12px;border-bottom:1px solid #f3f4f6;}

        /* ════ DOSSIER ÉTUDIANT ════ */
        .dossier-card{background:white;border-radius:16px;border:1px solid #e5e7eb;margin-bottom:24px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.05);transition:box-shadow .2s;}
        .dossier-card:hover{box-shadow:0 6px 20px rgba(0,0,0,.09);}
        .dossier-header{background:linear-gradient(135deg,#1a4ba0 0%,#2563eb 100%);padding:20px 24px;color:white;display:flex;align-items:center;gap:16px;}
        .dossier-avatar{width:52px;height:52px;border-radius:50%;background:rgba(255,255,255,.2);border:2px solid rgba(255,255,255,.35);display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:800;flex-shrink:0;}
        .dossier-header-info{flex:1;}
        .dossier-nom{font-size:17px;font-weight:700;margin-bottom:3px;}
        .dossier-meta{font-size:12px;opacity:.8;display:flex;gap:14px;flex-wrap:wrap;}
        .dossier-offre{background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.25);border-radius:8px;padding:6px 14px;font-size:12px;font-weight:600;white-space:nowrap;}
        .dossier-body{padding:20px 24px;}
        .section-block{margin-bottom:20px;}
        .section-label{font-size:10px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:#1a4ba0;margin-bottom:10px;display:flex;align-items:center;gap:8px;}
        .section-label::after{content:'';flex:1;height:1.5px;background:linear-gradient(90deg,#bfdbfe,transparent);}
        .parcours-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:10px;margin-bottom:4px;}
        .parcours-item{background:#f8faff;border:1px solid #dbeafe;border-radius:10px;padding:12px 14px;}
        .parcours-item-icon{font-size:18px;margin-bottom:5px;}
        .parcours-item-type{font-size:9px;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:#93c5fd;margin-bottom:3px;}
        .parcours-item-title{font-size:13px;font-weight:700;color:#1e3a5f;line-height:1.3;}
        .parcours-item-sub{font-size:11px;color:#64748b;margin-top:3px;}
        .skill-chip{display:inline-block;padding:4px 10px;border-radius:6px;font-size:11px;font-weight:600;background:#dbeafe;color:#1e40af;margin:3px 3px 0 0;}
        .lang-item{display:inline-flex;align-items:center;gap:5px;background:#f0fdf4;border:1px solid #a7f3d0;border-radius:20px;padding:3px 10px;font-size:12px;font-weight:600;color:#166534;margin:3px 3px 0 0;}
        .moy-grid{display:flex;gap:8px;flex-wrap:wrap;}
        .moy-chip{display:flex;flex-direction:column;align-items:center;background:white;border:1.5px solid #e5e7eb;border-radius:10px;padding:10px 16px;min-width:110px;text-align:center;}
        .moy-chip .mc-val{font-size:18px;font-weight:800;line-height:1;}
        .moy-chip .mc-cycle{font-size:10px;color:#64748b;font-weight:500;margin-top:3px;}
        .moy-chip .mc-mention{font-size:9px;font-weight:700;border-radius:10px;padding:2px 7px;margin-top:4px;}
        .certif-list{font-size:13px;color:#374151;line-height:1.7;}
        .certif-list li{margin-left:16px;margin-bottom:2px;}
        .msg-candidat{background:#fafbff;border-left:3px solid #93c5fd;border-radius:0 8px 8px 0;padding:10px 14px;font-size:13px;color:#374151;font-style:italic;margin-bottom:16px;}

        /* ════ DOCUMENTS ════ */
        .docs-grid{display:flex;gap:10px;flex-wrap:wrap;}
        .doc-item{display:flex;align-items:center;gap:9px;background:#f8faff;border:1px solid #bfdbfe;border-radius:9px;padding:9px 14px;text-decoration:none;transition:all .15s;min-width:180px;}
        .doc-item:hover{background:#eff6ff;border-color:#1a4ba0;box-shadow:0 2px 8px rgba(26,75,160,.1);}
        .doc-item.doc-generated{background:#f0fdf4;border-color:#a7f3d0;}
        .doc-item.doc-generated:hover{background:#dcfce7;border-color:#166534;}
        .doc-item.doc-manquant{background:#fef9c3;border-color:#fde047;opacity:.7;cursor:default;pointer-events:none;}
        .doc-icon{font-size:22px;flex-shrink:0;}
        .doc-info{flex:1;overflow:hidden;}
        .doc-name{font-size:12px;font-weight:700;color:#1a4ba0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
        .doc-item.doc-generated .doc-name{color:#166534;}
        .doc-item.doc-manquant .doc-name{color:#854d0e;}
        .doc-type{font-size:10px;color:#64748b;margin-top:1px;}
        .doc-size{font-size:10px;color:#94a3b8;}
        .doc-none{font-size:13px;color:#94a3b8;font-style:italic;padding:8px 0;}
        .doc-arrow{flex-shrink:0;}

        /* ════ FOOTER DÉCISION ════ */
        .dossier-footer{border-top:1px solid #e5e7eb;padding:16px 24px;background:#fafbff;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;}
        .dossier-footer-left{display:flex;align-items:center;gap:10px;}
        .statut-current{display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600;color:#374151;}
        .decision-form{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
        .decision-select{padding:8px 12px;border:1.5px solid #d1d5db;border-radius:7px;font-size:13px;font-weight:600;cursor:pointer;background:white;color:#374151;outline:none;font-family:'Segoe UI',sans-serif;}
        .decision-select:focus{border-color:#1a4ba0;}
        .btn-decision{padding:9px 20px;background:#1a4ba0;color:white;border:none;border-radius:7px;font-size:13px;font-weight:700;cursor:pointer;font-family:'Segoe UI',sans-serif;display:flex;align-items:center;gap:6px;transition:background .15s;}
        .btn-decision:hover{background:#163d84;}
        .empty-dossier{text-align:center;padding:60px 20px;background:white;border-radius:16px;border:1px solid #e5e7eb;}

        /* ════ WIZARD ════ */
        .wizard-progress{display:flex;align-items:center;margin-bottom:28px;}
        .wp-step{display:flex;flex-direction:column;align-items:center;}
        .wp-dot{width:34px;height:34px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;transition:all .2s;}
        .wp-dot.active{background:#1a4ba0;color:#fff;} .wp-dot.done{background:#16a34a;color:#fff;} .wp-dot.inactive{background:#f3f4f6;color:#9ca3af;border:1.5px solid #e5e7eb;}
        .wp-label{font-size:11px;color:#6b7280;margin-top:5px;white-space:nowrap;}
        .wp-line{flex:1;height:2px;background:#e5e7eb;margin:0 4px 18px;} .wp-line.done-line{background:#16a34a;}
        .wizard-panel{display:none;} .wizard-panel.active-panel{display:block;}
        .wiz-section-title{font-size:16px;font-weight:700;color:#1a4ba0;margin-bottom:4px;}
        .wiz-section-sub{font-size:13px;color:#6b7280;margin-bottom:20px;}
        .wiz-grid2{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
        .wiz-field{margin-bottom:14px;}
        .wiz-field label{display:block;font-size:13px;font-weight:600;color:#374151;margin-bottom:5px;margin-top:0;}
        .wiz-field input,.wiz-field select,.wiz-field textarea{width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:7px;font-size:14px;outline:none;font-family:'Segoe UI',sans-serif;}
        .wiz-field input:focus,.wiz-field select:focus,.wiz-field textarea:focus{border-color:#1a4ba0;box-shadow:0 0 0 3px rgba(26,75,160,.08);}
        .wiz-field textarea{resize:vertical;min-height:85px;}
        .wiz-hint{font-size:11px;color:#9ca3af;margin-top:4px;}
        .req{color:#e24b4a;margin-left:2px;}
        .tag-row{display:flex;flex-wrap:wrap;gap:7px;margin-top:6px;}
        .wiz-tag{padding:5px 13px;border:1.5px solid #e5e7eb;border-radius:20px;font-size:12px;color:#6b7280;cursor:pointer;transition:all .15s;background:#f9fafb;user-select:none;}
        .wiz-tag.sel{background:#eff6ff;border-color:#1a4ba0;color:#1a4ba0;font-weight:600;}
        .radio-row{display:flex;gap:8px;flex-wrap:wrap;margin-top:6px;}
        .wiz-radio{padding:7px 16px;border:1.5px solid #e5e7eb;border-radius:20px;font-size:13px;cursor:pointer;color:#6b7280;background:#f9fafb;transition:all .15s;user-select:none;}
        .wiz-radio.sel{background:#eff6ff;border-color:#1a4ba0;color:#1a4ba0;font-weight:600;}
        .wiz-footer{display:flex;justify-content:space-between;align-items:center;margin-top:24px;padding-top:16px;border-top:1px solid #e5e7eb;}
        .wiz-step-info{font-size:12px;color:#9ca3af;}
        .btn-wiz-prev{padding:9px 18px;border:1.5px solid #d1d5db;border-radius:7px;background:transparent;font-size:14px;cursor:pointer;color:#6b7280;font-family:'Segoe UI',sans-serif;}
        .btn-wiz-prev:hover{background:#f9fafb;}
        .btn-wiz-next{padding:9px 22px;border:none;border-radius:7px;background:#1a4ba0;color:white;font-size:14px;font-weight:700;cursor:pointer;font-family:'Segoe UI',sans-serif;}
        .btn-wiz-next:hover{background:#163d84;}
        .preview-row{background:#f9fafb;border-radius:8px;padding:10px 14px;margin-bottom:10px;}
        .preview-lbl{font-size:11px;color:#9ca3af;text-transform:uppercase;letter-spacing:.04em;margin-bottom:3px;}
        .preview-val{font-size:14px;color:#111827;}
        .prev-badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:12px;background:#eff6ff;color:#1a4ba0;margin:2px 3px 2px 0;font-weight:600;}
        .info-box{background:#eff6ff;border-left:3px solid #1a4ba0;border-radius:0 7px 7px 0;padding:10px 14px;font-size:13px;color:#374151;margin-top:16px;}

        /* ════ STAGIAIRES ════ */
        .stag-card{background:white;border-radius:14px;border:1px solid #e5e7eb;padding:20px 22px;margin-bottom:14px;transition:box-shadow .2s;animation:fadeIn .3s ease both;}
        .stag-card:hover{box-shadow:0 6px 20px rgba(0,0,0,.08);border-color:#bfdbfe;}

        /* ════ ÉVALUATION ════ */
        .eval-page-header{margin-bottom:24px;}
        .eval-page-header h2{font-size:24px;font-weight:800;color:#111827;margin-bottom:4px;}
        .eval-page-header p{font-size:14px;color:#6b7280;}
        .eval-stats{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:24px;}
        .eval-stat{background:white;border:1px solid #e5e7eb;border-radius:12px;padding:14px 18px;min-width:110px;display:flex;flex-direction:column;gap:3px;}
        .eval-stat .n{font-size:26px;font-weight:800;line-height:1;} .eval-stat .l{font-size:11px;color:#6b7280;font-weight:500;}
        .eval-stat.blue .n{color:#1d4ed8;} .eval-stat.green .n{color:#166534;} .eval-stat.yellow .n{color:#854d0e;} .eval-stat.red .n{color:#991b1b;} .eval-stat.purple .n{color:#6d28d9;}
        .eval-toolbar{background:white;border:1px solid #e5e7eb;border-radius:10px;padding:14px 18px;margin-bottom:20px;display:flex;gap:10px;flex-wrap:wrap;align-items:center;}
        .eval-toolbar input,.eval-toolbar select{padding:8px 12px;border:1.5px solid #e5e7eb;border-radius:7px;font-size:13px;outline:none;font-family:'Segoe UI',sans-serif;}
        .eval-toolbar input{flex:1;min-width:180px;} .eval-toolbar input:focus,.eval-toolbar select:focus{border-color:#1a4ba0;}
        .eval-count{font-size:13px;color:#6b7280;white-space:nowrap;margin-left:auto;}
        .eval-card{background:white;border-radius:14px;border:1px solid #e5e7eb;margin-bottom:16px;overflow:hidden;transition:box-shadow .2s;}
        .eval-card:hover{box-shadow:0 6px 24px rgba(0,0,0,.08);}
        .eval-card.accepte{border-left:5px solid #16a34a;} .eval-card.en_attente{border-left:5px solid #d97706;} .eval-card.refuse{border-left:5px solid #dc2626;}
        .eval-card-header{padding:18px 22px;display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px;cursor:pointer;user-select:none;}
        .eval-card-header:hover{background:#fafafa;}
        .eval-avatar{width:50px;height:50px;border-radius:50%;background:linear-gradient(135deg,#1a4ba0,#3b82f6);display:flex;align-items:center;justify-content:center;font-size:18px;font-weight:800;color:white;flex-shrink:0;}
        .eval-name{font-size:16px;font-weight:700;color:#111827;margin-bottom:2px;}
        .eval-meta{font-size:13px;color:#6b7280;}
        .eval-offre-tag{display:inline-flex;align-items:center;gap:5px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:6px;padding:3px 10px;font-size:12px;font-weight:600;color:#1d4ed8;margin-top:5px;}
        .eval-header-right{display:flex;flex-direction:column;align-items:flex-end;gap:6px;}
        .eval-toggle-btn{font-size:12px;color:#6b7280;display:flex;align-items:center;gap:4px;padding:4px 10px;border-radius:6px;background:#f3f4f6;border:1px solid #e5e7eb;cursor:pointer;font-family:'Segoe UI',sans-serif;transition:background .15s;}
        .eval-toggle-btn:hover{background:#e5e7eb;}
        .eval-summary{display:flex;flex-wrap:wrap;gap:6px;padding:0 22px 14px;}
        .eval-sum-chip{display:inline-flex;align-items:center;gap:4px;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700;border:1px solid;}
        .eval-sum-label{font-size:10px;color:#9ca3af;margin-right:2px;}
        .eval-form-panel{display:none;border-top:1px solid #e5e7eb;padding:24px 22px;background:#fafbff;}
        .eval-form-panel.open{display:block;}
        .eval-form-title{font-size:15px;font-weight:700;color:#1a4ba0;margin-bottom:18px;display:flex;align-items:center;gap:8px;padding-bottom:12px;border-top:1.5px solid #dbeafe;}
        .eval-criteria-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px;margin-bottom:20px;}
        .eval-criterion{background:white;border:1.5px solid #e5e7eb;border-radius:10px;padding:14px 16px;transition:border-color .15s;}
        .eval-criterion:focus-within{border-color:#1a4ba0;box-shadow:0 0 0 3px rgba(26,75,160,.06);}
        .eval-criterion-label{font-size:12px;font-weight:700;color:#374151;margin-bottom:10px;display:flex;align-items:center;gap:6px;}
        .apprec-group{display:flex;flex-wrap:wrap;gap:5px;}
        .apprec-btn{padding:5px 10px;border-radius:6px;font-size:11px;font-weight:700;cursor:pointer;border:1.5px solid #e5e7eb;background:#f9fafb;color:#6b7280;transition:all .15s;font-family:'Segoe UI',sans-serif;}
        .apprec-btn:hover{border-color:#1a4ba0;color:#1a4ba0;background:#eff6ff;}
        .apprec-btn.sel-Insuffisant{background:#fee2e2;color:#991b1b;border-color:#fca5a5;}
        .apprec-btn.sel-Passable{background:#fef9c3;color:#854d0e;border-color:#fde047;}
        .apprec-btn.sel-Bien{background:#eff6ff;color:#1a4ba0;border-color:#bfdbfe;}
        .apprec-btn.sel-Tres-Bien{background:#dbeafe;color:#1d4ed8;border-color:#93c5fd;}
        .apprec-btn.sel-Excellent{background:#dcfce7;color:#166534;border-color:#a7f3d0;}
        .note-generale-section,.recommandation-section{background:white;border:1.5px solid #e5e7eb;border-radius:10px;padding:16px 18px;margin-bottom:16px;}
        .note-generale-section .ng-label,.recommandation-section .rec-label{font-size:13px;font-weight:700;color:#374151;margin-bottom:10px;display:flex;align-items:center;gap:6px;}
        .apprec-group-lg,.rec-group{display:flex;flex-wrap:wrap;gap:8px;}
        .apprec-btn-lg,.rec-btn{padding:8px 16px;border-radius:8px;font-size:13px;font-weight:700;cursor:pointer;border:1.5px solid #e5e7eb;background:#f9fafb;color:#6b7280;transition:all .15s;font-family:'Segoe UI',sans-serif;}
        .apprec-btn-lg:hover,.rec-btn:hover{border-color:#1a4ba0;background:#eff6ff;color:#1a4ba0;}
        .apprec-btn-lg.sel-Insuffisant{background:#fee2e2;color:#991b1b;border-color:#fca5a5;}
        .apprec-btn-lg.sel-Passable{background:#fef9c3;color:#854d0e;border-color:#fde047;}
        .apprec-btn-lg.sel-Bien{background:#eff6ff;color:#1a4ba0;border-color:#bfdbfe;}
        .apprec-btn-lg.sel-Tres-Bien{background:#dbeafe;color:#1d4ed8;border-color:#93c5fd;}
        .apprec-btn-lg.sel-Excellent{background:#dcfce7;color:#166534;border-color:#a7f3d0;}
        .rec-btn.sel{background:#1a4ba0;color:white;border-color:#1a4ba0;}
        .eval-comment-section{margin-bottom:16px;}
        .eval-comment-section label{font-size:13px;font-weight:700;color:#374151;display:flex;align-items:center;gap:6px;margin-bottom:8px;}
        .eval-comment-section textarea{width:100%;padding:10px 14px;border:1.5px solid #e5e7eb;border-radius:8px;font-size:13px;min-height:90px;resize:vertical;outline:none;font-family:'Segoe UI',sans-serif;}
        .eval-comment-section textarea:focus{border-color:#1a4ba0;box-shadow:0 0 0 3px rgba(26,75,160,.06);}
        .eval-form-footer{display:flex;justify-content:flex-end;gap:10px;padding-top:16px;border-top:1px solid #e5e7eb;}
        .btn-cancel-eval{padding:9px 18px;border:1.5px solid #d1d5db;border-radius:7px;background:white;font-size:13px;color:#6b7280;cursor:pointer;font-family:'Segoe UI',sans-serif;}
        .btn-save-eval{padding:9px 22px;background:#1a4ba0;color:white;border:none;border-radius:7px;font-size:13px;font-weight:700;cursor:pointer;font-family:'Segoe UI',sans-serif;display:flex;align-items:center;gap:6px;}
        .btn-save-eval:hover{background:#163d84;}
        .badge-evalued{display:inline-flex;align-items:center;gap:4px;background:#f0fdf4;border:1px solid #a7f3d0;border-radius:20px;padding:3px 10px;font-size:11px;font-weight:700;color:#166534;}
        .toast-success{position:fixed;bottom:24px;right:24px;background:#166534;color:white;padding:12px 20px;border-radius:10px;font-size:14px;font-weight:600;box-shadow:0 8px 24px rgba(0,0,0,.2);z-index:999;display:flex;align-items:center;gap:8px;animation:slideUp .3s ease;}

        @keyframes fadeIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
        @keyframes slideUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
        @media(max-width:700px){.parcours-grid,.eval-criteria-grid{grid-template-columns:1fr;}.dossier-header{flex-direction:column;}.decision-form{flex-direction:column;}}
    </style>
</head>
<body>
<nav class="navbar">
    <span class="brand">🏢 StageConnect</span>
    <div style="display:flex;align-items:center">
        <span style="font-size:14px;opacity:.9">Bonjour, <?= htmlspecialchars($user_nom) ?></span>
        <a href="logout.php" class="logout">Déconnexion</a>
    </div>
</nav>
<div class="layout">
    <nav class="sidebar">
        <a href="?page=offres"     class="<?= $page==='offres'    ?'active':'' ?>"><span>📋</span> Mes offres</a>
        <a href="?page=publier"    class="<?= $page==='publier'   ?'active':'' ?>"><span>➕</span> Publier une offre</a>
        <a href="?page=candidats"  class="<?= $page==='candidats' ?'active':'' ?>"><span>👥</span> Candidatures</a>
        <a href="?page=stagiaires" class="<?= $page==='stagiaires'?'active':'' ?>"><span>🎓</span> Suivi stagiaires</a>
        <a href="?page=cursus"     class="<?= $page==='cursus'    ?'active':'' ?>"><span>📊</span> Évaluation stagiaires</a>
    </nav>

    <main class="content">

    <?php if ($page === 'offres'): ?>
        <h2 class="page-title">Mes offres de stage</h2>
        <?php if (empty($offres)): ?><p class="empty">Aucune offre publiée. <a href="?page=publier">Publier une offre</a></p><?php endif; ?>
        <?php foreach ($offres as $o): ?>
        <div class="card">
            <div style="display:flex;justify-content:space-between;align-items:start">
                <div>
                    <h3 style="font-size:16px;font-weight:600;margin-bottom:6px"><?= htmlspecialchars($o['titre']) ?></h3>
                    <div style="font-size:13px;color:#6b7280;margin-bottom:8px">📍 <?= htmlspecialchars($o['lieu']??'') ?> &nbsp;|&nbsp; ⏱ <?= htmlspecialchars($o['duree']??'') ?></div>
                    <span class="badge <?= $o['statut']==='ouvert'?'badge-green':'badge-gray' ?>"><?= $o['statut']==='ouvert'?'🟢 Ouvert':'⚫ Fermé' ?></span>
                </div>
                <?php if ($o['statut']==='ouvert'): ?>
                <form method="POST"><input type="hidden" name="action" value="fermer_offre"><input type="hidden" name="offre_id" value="<?= $o['id'] ?>"><button type="submit" class="btn btn-danger btn-sm">Fermer</button></form>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>

    <?php elseif ($page === 'publier'): ?>
        <h2 class="page-title">Publier une offre de stage</h2>
        <div class="card">
            <div class="wizard-progress" id="wizProgress"></div>
            <form method="POST" id="wizForm">
                <input type="hidden" name="action" value="publier_offre">
                <input type="hidden" name="competences" id="hidCompetences">
                <input type="hidden" name="avantages"   id="hidAvantages">
                <input type="hidden" name="remote"      id="hidRemote" value="Non">
                <div class="wizard-panel active-panel" id="step-0">
                    <p class="wiz-section-title">Informations sur le poste</p>
                    <p class="wiz-section-sub">Décrivez le poste et le contexte du stage</p>
                    <div class="wiz-field"><label>Titre du poste<span class="req">*</span></label><input type="text" name="titre" id="f_titre" placeholder="ex : Développeur Web Full-Stack" required></div>
                    <div class="wiz-grid2">
                        <div class="wiz-field"><label>Secteur d'activité</label><select name="secteur" id="f_secteur"><option value="">-- Choisir --</option><option>Technologie</option><option>Finance</option><option>Marketing</option><option>Santé</option><option>Éducation</option><option>Droit</option><option>Commerce</option><option>Autre</option></select></div>
                        <div class="wiz-field"><label>Nombre de postes</label><input type="number" name="nb_postes" id="f_nbPostes" min="1" value="1"></div>
                    </div>
                    <div class="wiz-field"><label>Description du stage<span class="req">*</span></label><textarea name="description" id="f_description" rows="4" placeholder="Présentez l'entreprise et le contexte du stage..." required></textarea></div>
                    <div class="wiz-field"><label>Missions principales</label><textarea name="missions" id="f_missions" rows="3" placeholder="• Mission 1&#10;• Mission 2&#10;• Mission 3"></textarea></div>
                </div>
                <div class="wizard-panel" id="step-1">
                    <p class="wiz-section-title">Conditions du stage</p>
                    <p class="wiz-section-sub">Lieu, durée et modalités pratiques</p>
                    <div class="wiz-grid2">
                        <div class="wiz-field"><label>Ville / Lieu<span class="req">*</span></label><input type="text" name="lieu" id="f_lieu" placeholder="ex : Dakar, Plateau"></div>
                        <div class="wiz-field"><label>Durée<span class="req">*</span></label><input type="text" name="duree" id="f_duree" placeholder="ex : 3 mois, 6 mois"></div>
                    </div>
                    <div class="wiz-field"><label>Date de début</label><input type="date" name="date_debut" id="f_dateDebut"></div>
                    <div class="wiz-field"><label>Télétravail possible ?</label><div class="radio-row" id="remoteGroup"><div class="wiz-radio sel" data-val="Non">Non</div><div class="wiz-radio" data-val="Partiel">Partiel</div><div class="wiz-radio" data-val="Oui">Oui</div></div></div>
                    <div class="wiz-field"><label>Rémunération / Indemnité</label><input type="text" name="remuneration" id="f_remuneration" placeholder="ex : 75 000 FCFA / mois"><p class="wiz-hint">💡 Indiquer la rémunération augmente les candidatures de 40%</p></div>
                </div>
                <div class="wizard-panel" id="step-2">
                    <p class="wiz-section-title">Profil recherché</p>
                    <p class="wiz-section-sub">Définissez le niveau et les compétences attendues</p>
                    <div class="wiz-grid2">
                        <div class="wiz-field"><label>Niveau d'études requis</label><select name="niveau_etudes" id="f_niveau"><option value="">-- Choisir --</option><option>Bac</option><option>Bac+2</option><option>Bac+3 (Licence)</option><option>Bac+4</option><option>Bac+5 (Master)</option><option>Doctorat</option></select></div>
                        <div class="wiz-field"><label>Domaine de formation</label><input type="text" name="formation" id="f_formation" placeholder="ex : Informatique, Gestion"></div>
                    </div>
                    <div class="wiz-field"><label>Compétences clés</label><div class="tag-row" id="compTags"><?php foreach(['HTML/CSS','JavaScript','React','Python','Java','Node.js','Marketing','Comptabilité','Droit','Communication','Design','Data','PHP','Excel','Management'] as $comp): ?><div class="wiz-tag" data-val="<?= $comp ?>"><?= $comp ?></div><?php endforeach; ?></div><p class="wiz-hint">Cliquez pour sélectionner</p></div>
                    <div class="wiz-field"><label>Langues requises</label><input type="text" name="langues" id="f_langues" placeholder="ex : Français (courant), Anglais (intermédiaire)"></div>
                </div>
                <div class="wizard-panel" id="step-3">
                    <p class="wiz-section-title">Avantages & Contact</p>
                    <p class="wiz-section-sub">Ce que vous offrez au stagiaire</p>
                    <div class="wiz-field"><label>Avantages proposés</label><div class="tag-row" id="avtTags"><?php foreach(['Indemnité mensuelle','Transport pris en charge','Repas offerts','Télétravail partiel','Formation certifiante','Possibilité d\'embauche','Mentorat dédié','Attestation de stage'] as $avt): ?><div class="wiz-tag" data-val="<?= htmlspecialchars($avt) ?>"><?= htmlspecialchars($avt) ?></div><?php endforeach; ?></div></div>
                    <div class="wiz-field" style="margin-top:16px"><label>Contact / Référent RH</label><input type="text" name="contact" id="f_contact" placeholder="ex : rh@entreprise.sn"><p class="wiz-hint">Visible uniquement après acceptation</p></div>
                    <div class="info-box">Votre offre sera examinée sous 24h avant publication.</div>
                </div>
                <div class="wizard-panel" id="step-4"><p class="wiz-section-title">Aperçu de l'offre</p><p class="wiz-section-sub">Vérifiez les informations avant de publier</p><div id="previewContent"></div></div>
                <div class="wiz-footer"><button type="button" class="btn-wiz-prev" id="wizPrev">← Retour</button><span class="wiz-step-info" id="wizStepInfo">Étape 1 sur 5</span><button type="button" class="btn-wiz-next" id="wizNext">Étape suivante →</button></div>
            </form>
        </div>
        <script>
        (function(){const STEPS=['Poste','Conditions','Profil','Avantages','Aperçu'],TOTAL=STEPS.length;let current=0,selComp=[],selAvt=[],remote='Non';function buildProgress(){const bar=document.getElementById('wizProgress');bar.innerHTML='';STEPS.forEach((lbl,i)=>{const wrap=document.createElement('div');wrap.className='wp-step';const dot=document.createElement('div');dot.className='wp-dot '+(i<current?'done':i===current?'active':'inactive');dot.textContent=i<current?'✓':(i+1);const label=document.createElement('div');label.className='wp-label';label.textContent=lbl;wrap.appendChild(dot);wrap.appendChild(label);bar.appendChild(wrap);if(i<TOTAL-1){const line=document.createElement('div');line.className='wp-line'+(i<current?' done-line':'');bar.appendChild(line);}});}
        function showPanel(){document.querySelectorAll('.wizard-panel').forEach((p,i)=>p.classList.toggle('active-panel',i===current));document.getElementById('wizStepInfo').textContent='Étape '+(current+1)+' sur '+TOTAL;document.getElementById('wizPrev').textContent=current===0?'✕ Annuler':'← Retour';document.getElementById('wizNext').textContent=current===TOTAL-1?'✅ Publier l\'offre':'Étape suivante →';if(current===TOTAL-1)buildPreview();buildProgress();}
        document.querySelectorAll('#compTags .wiz-tag').forEach(t=>{t.addEventListener('click',()=>{const v=t.dataset.val,idx=selComp.indexOf(v);if(idx>-1){selComp.splice(idx,1);t.classList.remove('sel');}else{selComp.push(v);t.classList.add('sel');}});});
        document.querySelectorAll('#avtTags .wiz-tag').forEach(t=>{t.addEventListener('click',()=>{const v=t.dataset.val,idx=selAvt.indexOf(v);if(idx>-1){selAvt.splice(idx,1);t.classList.remove('sel');}else{selAvt.push(v);t.classList.add('sel');}});});
        document.querySelectorAll('#remoteGroup .wiz-radio').forEach(r=>{r.addEventListener('click',()=>{remote=r.dataset.val;document.querySelectorAll('#remoteGroup .wiz-radio').forEach(x=>x.classList.remove('sel'));r.classList.add('sel');document.getElementById('hidRemote').value=remote;});});
        function pRow(lbl,val){return`<div class="preview-row"><div class="preview-lbl">${lbl}</div><div class="preview-val">${val||'—'}</div></div>`;}
        function buildPreview(){document.getElementById('hidCompetences').value=selComp.join(', ');document.getElementById('hidAvantages').value=selAvt.join(', ');const titre=document.getElementById('f_titre').value,lieu=document.getElementById('f_lieu').value,duree=document.getElementById('f_duree').value,date=document.getElementById('f_dateDebut').value,remun=document.getElementById('f_remuneration').value,niveau=document.getElementById('f_niveau').value,formation=document.getElementById('f_formation').value,langues=document.getElementById('f_langues').value;const compBadges=selComp.length?selComp.map(c=>`<span class="prev-badge">${c}</span>`).join(''):'—';const avtBadges=selAvt.length?selAvt.map(a=>`<span class="prev-badge">${a}</span>`).join(''):'—';document.getElementById('previewContent').innerHTML=pRow('Titre du poste',titre)+`<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">${pRow('Lieu',lieu)}${pRow('Durée',duree)}</div>`+`<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">${pRow('Date de début',date)}${pRow('Télétravail',remote)}</div>`+pRow('Rémunération',remun||'Non précisée')+pRow('Niveau requis',(niveau||'—')+(formation?' · '+formation:''))+pRow('Langues',langues)+`<div class="preview-row"><div class="preview-lbl">Compétences</div><div class="preview-val">${compBadges}</div></div>`+`<div class="preview-row"><div class="preview-lbl">Avantages</div><div class="preview-val">${avtBadges}</div></div>`;}
        document.getElementById('wizNext').addEventListener('click',()=>{if(current===TOTAL-1){document.getElementById('hidCompetences').value=selComp.join(', ');document.getElementById('hidAvantages').value=selAvt.join(', ');document.getElementById('wizForm').submit();}else{current++;showPanel();}});
        document.getElementById('wizPrev').addEventListener('click',()=>{if(current===0){window.location.href='?page=offres';}else{current--;showPanel();}});
        showPanel();})();
        </script>

    <?php elseif ($page === 'candidats'): ?>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
            <div>
                <h2 class="page-title" style="margin-bottom:4px">👥 Dossiers des candidats</h2>
                <p style="font-size:13px;color:#6b7280">Consultez le dossier complet de chaque candidat avant de prendre votre décision</p>
            </div>
            <span style="background:#eff6ff;color:#1a4ba0;font-size:13px;font-weight:700;padding:6px 16px;border-radius:20px;border:1px solid #bfdbfe">
                <?= count($candidatures) ?> candidature<?= count($candidatures)>1?'s':'' ?>
            </span>
        </div>

        <?php if (empty($candidatures)): ?>
        <div class="empty-dossier">
            <div style="font-size:48px;margin-bottom:14px">📭</div>
            <div style="font-size:16px;font-weight:700;color:#374151;margin-bottom:6px">Aucune candidature reçue</div>
            <p style="font-size:13px;color:#9ca3af">Les candidatures apparaîtront ici dès qu'un étudiant postulera à l'une de vos offres.</p>
        </div>
        <?php endif; ?>

        <?php foreach ($candidatures as $cand):

            $docs_stmt->execute([$cand['etudiant_id']]);
            $docs_bib = $docs_stmt->fetchAll(PDO::FETCH_ASSOC);
            $docs_by_type = [];
            foreach ($docs_bib as $d) {
                if (!isset($docs_by_type[$d['type_doc']])) {
                    $docs_by_type[$d['type_doc']] = $d;
                }
            }

            $moyennes = getMoyennesEtudiant($pdo, (int)$cand['etudiant_id']);

            $has_primaire = !empty($cand['ecole_primaire']);
            $has_college  = !empty($cand['college']);
            $has_bac      = !empty($cand['serie_bac']) || !empty($cand['lycee']);
            $has_licence  = !empty($cand['etablissement_licence']) || !empty($cand['filiere_licence']);
            $has_master   = !empty($cand['etablissement_master'])  || !empty($cand['filiere_master']);
            $has_doct     = !empty($cand['etablissement_doctorat']);
            $has_skills   = !empty($cand['cursus_competences']);
            $has_langues  = !empty($cand['cursus_langues']);
            $has_certif   = !empty($cand['formations_certifications']);

            $initiale    = mb_strtoupper(mb_substr(($cand['etudiant_prenom']??'')?:$cand['etudiant_nom'],0,1));
            $nom_complet = trim(($cand['etudiant_prenom']??'').' '.$cand['etudiant_nom']);

            $badge_class = match($cand['statut']) {'accepte'=>'badge-green','refuse'=>'badge-red',default=>'badge-yellow'};
            $badge_label = match($cand['statut']) {'accepte'=>'✔ Accepté','refuse'=>'✗ Refusé',default=>'⏳ En attente'};

            // ══ Documents joints à la candidature ══
            $docs_candidature = [];
            if (!empty($cand['cv_path'])) {
                $docs_candidature[] = ['label'=>'CV','chemin'=>$cand['cv_path'],'icon'=>'📄','source'=>'candidature'];
            }
            if (!empty($cand['lm_path'])) {
                $docs_candidature[] = ['label'=>'Lettre de motivation','chemin'=>$cand['lm_path'],'icon'=>'✉️','source'=>'candidature'];
            }
            if (!empty($cand['releve_path'])) {
                $docs_candidature[] = ['label'=>'Relevé de notes','chemin'=>$cand['releve_path'],'icon'=>'📋','source'=>'candidature'];
            }

            // ══ Documents générés par le système ══
            $docs_gen = [];
            if (!empty($cand['cv_pdf_path']))         $docs_gen[] = ['label'=>'CV PDF','chemin'=>$cand['cv_pdf_path'],'icon'=>'📄'];
            if (!empty($cand['releve_licence_path']))  $docs_gen[] = ['label'=>'Relevé Licence','chemin'=>$cand['releve_licence_path'],'icon'=>'📋'];
            if (!empty($cand['releve_master_path']))   $docs_gen[] = ['label'=>'Relevé Master','chemin'=>$cand['releve_master_path'],'icon'=>'📋'];
            if (!empty($cand['releve_doctorat_path'])) $docs_gen[] = ['label'=>'Relevé Doctorat','chemin'=>$cand['releve_doctorat_path'],'icon'=>'📋'];

            $type_labels_bib = [
                'cv'             => 'CV',
                'releve_licence' => 'Relevé Licence',
                'releve_master'  => 'Relevé Master',
                'releve_doctorat'=> 'Relevé Doctorat',
                'autre'          => 'Document'
            ];
        ?>
        <div class="dossier-card" id="dossier_<?= $cand['id'] ?>">

            <div class="dossier-header">
                <div class="dossier-avatar"><?= $initiale ?></div>
                <div class="dossier-header-info">
                    <div class="dossier-nom"><?= htmlspecialchars($nom_complet) ?></div>
                    <div class="dossier-meta">
                        <span>✉ <?= htmlspecialchars($cand['etudiant_email']) ?></span>
                        <?php if (!empty($cand['etudiant_telephone'])): ?><span>📞 <?= htmlspecialchars($cand['etudiant_telephone']) ?></span><?php endif; ?>
                        <span>📅 Candidaté le <?= date('d/m/Y', strtotime($cand['created_at'])) ?></span>
                    </div>
                </div>
                <div style="display:flex;flex-direction:column;align-items:flex-end;gap:8px">
                    <div class="dossier-offre">🎯 <?= htmlspecialchars($cand['offre_titre']) ?></div>
                    <span class="badge <?= $badge_class ?>"><?= $badge_label ?></span>
                </div>
            </div>

            <div class="dossier-body">

                <?php if (!empty($cand['message'])): ?>
                <div class="msg-candidat">💬 "<?= nl2br(htmlspecialchars($cand['message'])) ?>"</div>
                <?php endif; ?>

                <?php if (!empty($moyennes)): ?>
                <div class="section-block">
                    <div class="section-label">📊 Résultats académiques</div>
                    <div class="moy-grid">
                        <?php foreach ($moyennes as $cyc => $mv):
                            [$men,$col,$bg] = mentionFromMoy($mv['moy']);
                        ?>
                        <div class="moy-chip" style="border-color:<?= $bg === '#f3f4f6' ? '#e5e7eb' : $bg ?>">
                            <div class="mc-val" style="color:<?= $col ?>"><?= $mv['moy'] ?>/20</div>
                            <div class="mc-cycle"><?= ucfirst($cyc) ?> (<?= $mv['nb_ue'] ?> UE · <?= $mv['credits'] ?> crédits)</div>
                            <div class="mc-mention" style="background:<?= $bg ?>;color:<?= $col ?>"><?= $men ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($has_bac || $has_licence || $has_master || $has_doct || $has_college || $has_primaire): ?>
                <div class="section-block">
                    <div class="section-label">🎓 Parcours scolaire & académique</div>
                    <div class="parcours-grid">
                        <?php if ($has_primaire): ?>
                        <div class="parcours-item">
                            <div class="parcours-item-icon">🏫</div>
                            <div class="parcours-item-type">Cycle Primaire</div>
                            <div class="parcours-item-title"><?= htmlspecialchars($cand['ecole_primaire']) ?></div>
                            <?php if (!empty($cand['annee_primaire'])): ?><div class="parcours-item-sub">📅 <?= htmlspecialchars($cand['annee_primaire']) ?></div><?php endif; ?>
                            <?php if (!empty($cand['diplome_primaire'])): ?><div class="parcours-item-sub">🏅 <?= htmlspecialchars($cand['diplome_primaire']) ?></div><?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($has_college): ?>
                        <div class="parcours-item">
                            <div class="parcours-item-icon">🏫</div>
                            <div class="parcours-item-type">Collège / Moyen</div>
                            <div class="parcours-item-title"><?= htmlspecialchars($cand['college']) ?></div>
                            <?php if (!empty($cand['annee_college'])): ?><div class="parcours-item-sub">📅 <?= htmlspecialchars($cand['annee_college']) ?></div><?php endif; ?>
                            <?php if (!empty($cand['diplome_college'])): ?><div class="parcours-item-sub">🏅 <?= htmlspecialchars($cand['diplome_college']) ?></div><?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($has_bac): ?>
                        <div class="parcours-item">
                            <div class="parcours-item-icon">🎒</div>
                            <div class="parcours-item-type">Baccalauréat</div>
                            <div class="parcours-item-title"><?= !empty($cand['serie_bac'])?'Série '.$cand['serie_bac']:'' ?><?= !empty($cand['mention_bac'])?' — '.$cand['mention_bac']:'' ?></div>
                            <?php if (!empty($cand['lycee'])): ?><div class="parcours-item-sub">🏛 <?= htmlspecialchars($cand['lycee']) ?></div><?php endif; ?>
                            <?php if (!empty($cand['annee_obtention_bac'])): ?><div class="parcours-item-sub">📅 Obtenu en <?= htmlspecialchars($cand['annee_obtention_bac']) ?></div><?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($has_licence): ?>
                        <div class="parcours-item">
                            <div class="parcours-item-icon">📚</div>
                            <div class="parcours-item-type">Licence — Bac +3</div>
                            <div class="parcours-item-title"><?= htmlspecialchars($cand['filiere_licence']??'') ?></div>
                            <?php if (!empty($cand['niveau_licence'])): ?><div class="parcours-item-sub">📊 <?= htmlspecialchars($cand['niveau_licence']) ?></div><?php endif; ?>
                            <?php if (!empty($cand['etablissement_licence'])): ?><div class="parcours-item-sub">🏛 <?= htmlspecialchars($cand['etablissement_licence']) ?></div><?php endif; ?>
                            <?php if (!empty($cand['annee_licence'])): ?><div class="parcours-item-sub">📅 <?= htmlspecialchars($cand['annee_licence']) ?></div><?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($has_master): ?>
                        <div class="parcours-item">
                            <div class="parcours-item-icon">🎓</div>
                            <div class="parcours-item-type">Master — Bac +5</div>
                            <div class="parcours-item-title"><?= htmlspecialchars($cand['filiere_master']??'') ?></div>
                            <?php if (!empty($cand['niveau_master'])): ?><div class="parcours-item-sub">📊 <?= htmlspecialchars($cand['niveau_master']) ?></div><?php endif; ?>
                            <?php if (!empty($cand['etablissement_master'])): ?><div class="parcours-item-sub">🏛 <?= htmlspecialchars($cand['etablissement_master']) ?></div><?php endif; ?>
                            <?php if (!empty($cand['annee_master'])): ?><div class="parcours-item-sub">📅 <?= htmlspecialchars($cand['annee_master']) ?></div><?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($has_doct): ?>
                        <div class="parcours-item">
                            <div class="parcours-item-icon">🏅</div>
                            <div class="parcours-item-type">Doctorat — Bac +8</div>
                            <div class="parcours-item-title"><?= htmlspecialchars($cand['sujet_these']??'Doctorat en cours') ?></div>
                            <div class="parcours-item-sub">🏛 <?= htmlspecialchars($cand['etablissement_doctorat']) ?></div>
                            <?php if (!empty($cand['annee_doctorat'])): ?><div class="parcours-item-sub">📅 <?= htmlspecialchars($cand['annee_doctorat']) ?></div><?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($has_skills || $has_langues): ?>
                <div class="section-block">
                    <div class="section-label">💡 Compétences & Langues</div>
                    <?php if ($has_skills): ?>
                    <div style="margin-bottom:8px">
                        <?php foreach (array_filter(array_map('trim', explode(',', $cand['cursus_competences']))) as $sk): ?>
                        <span class="skill-chip"><?= htmlspecialchars($sk) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    <?php if ($has_langues): ?>
                    <div>
                        <?php foreach (array_filter(array_map('trim', explode("\n", $cand['cursus_langues']))) as $lang): ?>
                        <span class="lang-item">🌍 <?= htmlspecialchars($lang) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <?php if ($has_certif): ?>
                <div class="section-block">
                    <div class="section-label">🏅 Formations & Certifications</div>
                    <ul class="certif-list">
                        <?php foreach (array_filter(array_map('trim', explode("\n", $cand['formations_certifications']))) as $f): ?>
                        <li><?= htmlspecialchars($f) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

                <!-- ══ DOCUMENTS ══ -->
                <div class="section-block">
                    <div class="section-label">📎 Documents du candidat</div>
                    <div class="docs-grid">

                        <?php foreach ($docs_candidature as $doc):
                            $url = buildDocUrl($doc['chemin']);
                        ?>
                        <a href="<?= htmlspecialchars($url) ?>" target="_blank" rel="noopener" class="doc-item">
                            <div class="doc-icon"><?= $doc['icon'] ?></div>
                            <div class="doc-info">
                                <div class="doc-name"><?= htmlspecialchars($doc['label']) ?></div>
                                <div class="doc-type">Joint à la candidature</div>
                            </div>
                            <svg class="doc-arrow" width="14" height="14" fill="none" stroke="#1a4ba0" stroke-width="2" viewBox="0 0 24 24"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                        </a>
                        <?php endforeach; ?>

                        <?php foreach ($docs_by_type as $type => $doc):
                            $url = buildDocUrl($doc['chemin']);
                            $icon = ($type === 'cv') ? '📄' : '📋';
                            $label = $type_labels_bib[$type] ?? 'Document';
                            $nom_court = mb_strlen($doc['nom_fichier']) > 28 ? mb_substr($doc['nom_fichier'],0,25).'...' : $doc['nom_fichier'];
                        ?>
                        <a href="<?= htmlspecialchars($url) ?>" target="_blank" rel="noopener" class="doc-item">
                            <div class="doc-icon"><?= $icon ?></div>
                            <div class="doc-info">
                                <div class="doc-name"><?= htmlspecialchars($label) ?></div>
                                <div class="doc-type"><?= htmlspecialchars($nom_court) ?></div>
                                <?php if (!empty($doc['taille_ko'])): ?>
                                <div class="doc-size"><?= $doc['taille_ko'] ?> Ko — <?= date('d/m/Y', strtotime($doc['created_at'])) ?></div>
                                <?php endif; ?>
                            </div>
                            <svg class="doc-arrow" width="14" height="14" fill="none" stroke="#1a4ba0" stroke-width="2" viewBox="0 0 24 24"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                        </a>
                        <?php endforeach; ?>

                        <?php foreach ($docs_gen as $doc):
                            $url = buildDocUrl($doc['chemin']);
                        ?>
                        <a href="<?= htmlspecialchars($url) ?>" target="_blank" rel="noopener" class="doc-item doc-generated">
                            <div class="doc-icon"><?= $doc['icon'] ?></div>
                            <div class="doc-info">
                                <div class="doc-name"><?= htmlspecialchars($doc['label']) ?></div>
                                <div class="doc-type">Généré — StageConnect</div>
                            </div>
                            <svg class="doc-arrow" width="14" height="14" fill="none" stroke="#166534" stroke-width="2" viewBox="0 0 24 24"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                        </a>
                        <?php endforeach; ?>

                        <?php if (empty($docs_candidature) && empty($docs_by_type) && empty($docs_gen)): ?>
                        <div class="doc-none">📭 Aucun document disponible pour ce candidat.</div>
                        <?php endif; ?>

                    </div>
                </div>

            </div><!-- /dossier-body -->

            <div class="dossier-footer">
                <div class="dossier-footer-left">
                    <div class="statut-current">
                        Statut actuel : <span class="badge <?= $badge_class ?>"><?= $badge_label ?></span>
                    </div>
                </div>
                <form method="POST" class="decision-form">
                    <input type="hidden" name="action" value="changer_statut">
                    <input type="hidden" name="candidature_id" value="<?= $cand['id'] ?>">
                    <label style="font-size:12px;font-weight:600;color:#64748b;margin:0">Décision :</label>
                    <select name="statut" class="decision-select">
                        <option value="en_attente" <?= $cand['statut']==='en_attente'?'selected':'' ?>>⏳ Mettre en attente</option>
                        <option value="accepte"    <?= $cand['statut']==='accepte'   ?'selected':'' ?>>✅ Accepter</option>
                        <option value="refuse"     <?= $cand['statut']==='refuse'    ?'selected':'' ?>>❌ Refuser</option>
                    </select>
                    <button type="submit" class="btn-decision">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                        Mettre à jour
                    </button>
                </form>
            </div>

        </div><!-- /dossier-card -->
        <?php endforeach; ?>

    <?php elseif ($page === 'stagiaires'): ?>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:22px;flex-wrap:wrap;gap:12px">
            <div><h2 class="page-title" style="margin-bottom:4px">🎓 Suivi des stagiaires</h2><p style="font-size:13px;color:#6b7280">Stagiaires actuellement en poste dans votre entreprise</p></div>
            <span style="background:#dcfce7;color:#166534;font-size:13px;font-weight:700;padding:6px 16px;border-radius:20px;border:1px solid #a7f3d0">✅ <?= count($stagiaires) ?> stagiaire<?= count($stagiaires)>1?'s':'' ?> actif<?= count($stagiaires)>1?'s':'' ?></span>
        </div>
        <?php if (empty($stagiaires)): ?>
        <div style="background:white;border-radius:16px;border:1px solid #e5e7eb;padding:60px 20px;text-align:center">
            <div style="font-size:52px;margin-bottom:14px">🎓</div>
            <div style="font-size:16px;font-weight:700;color:#374151;margin-bottom:6px">Aucun stagiaire pour le moment</div>
            <p style="font-size:13px;color:#9ca3af">Les stagiaires dont la candidature est acceptée apparaîtront ici.</p>
            <a href="?page=candidats" style="display:inline-flex;align-items:center;gap:6px;margin-top:16px;padding:9px 20px;background:#1a4ba0;color:white;border-radius:8px;font-size:13px;font-weight:700;text-decoration:none">👥 Voir les candidatures</a>
        </div>
        <?php else: ?>
        <div style="background:white;border-radius:10px;border:1px solid #e5e7eb;padding:14px 18px;margin-bottom:20px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            <input type="text" id="searchStagiaire" placeholder="🔍 Rechercher par nom, offre, compétence..." oninput="filterStagiaires()" style="flex:1;min-width:200px;padding:8px 12px;border:1.5px solid #e5e7eb;border-radius:7px;font-size:13px;outline:none;font-family:'Segoe UI',sans-serif">
            <span id="stagCount" style="font-size:13px;color:#6b7280;white-space:nowrap"><?= count($stagiaires) ?> résultat<?= count($stagiaires)>1?'s':'' ?></span>
        </div>
        <div id="stagCards">
        <?php $ac=0; foreach ($stagiaires as $s):
            $init  = mb_strtoupper(mb_substr($s['nom']??'S',0,1));
            $skills= array_filter(array_map('trim', explode(',', $s['competences']??'')));
            $ss    = array_slice($skills,0,4);
            $sr    = max(0,count($skills)-4);
            $colors= ['#1a4ba0','#059669','#7c3aed','#b45309','#dc2626'];
            $acol  = $colors[$ac%count($colors)]; $ac++;
        ?>
        <div class="stag-card" data-search="<?= strtolower(htmlspecialchars($s['nom'].' '.($s['offre']??'').' '.($s['competences']??'').' '.($s['formation']??''))) ?>">
            <div style="display:flex;align-items:flex-start;gap:16px;margin-bottom:16px">
                <div style="width:52px;height:52px;border-radius:50%;background:<?= $acol ?>;display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:700;color:white;flex-shrink:0"><?= $init ?></div>
                <div style="flex:1"><div style="font-size:16px;font-weight:700;color:#111827;margin-bottom:2px"><?= htmlspecialchars($s['nom']) ?></div><div style="font-size:13px;color:#6b7280">📧 <?= htmlspecialchars($s['email']) ?></div></div>
                <span style="background:#dcfce7;color:#166534;font-size:11px;font-weight:700;padding:4px 10px;border-radius:20px;border:1px solid #a7f3d0">✅ En stage</span>
            </div>
            <div style="height:1px;background:#f3f4f6;margin-bottom:14px"></div>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px;margin-bottom:14px">
                <div><div style="font-size:10px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;color:#9ca3af;margin-bottom:4px">🎯 Poste</div><div style="font-size:13px;font-weight:600;color:#1a4ba0"><?= htmlspecialchars($s['offre']??'–') ?></div></div>
                <div><div style="font-size:10px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;color:#9ca3af;margin-bottom:4px">📚 Formation</div><div style="font-size:13px;font-weight:600;color:#374151"><?= htmlspecialchars($s['formation']??'–') ?></div></div>
                <?php if (!empty($s['etablissement'])): ?><div><div style="font-size:10px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;color:#9ca3af;margin-bottom:4px">🏛 Établissement</div><div style="font-size:13px;font-weight:600;color:#374151"><?= htmlspecialchars($s['etablissement']) ?></div></div><?php endif; ?>
            </div>
            <?php if (!empty($ss)): ?>
            <div style="margin-bottom:16px"><div style="font-size:10px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;color:#9ca3af;margin-bottom:7px">⚡ Compétences</div><div style="display:flex;flex-wrap:wrap;gap:6px"><?php foreach($ss as $sk): ?><span style="padding:4px 10px;border-radius:6px;font-size:12px;font-weight:600;background:#dbeafe;color:#1e40af"><?= htmlspecialchars($sk) ?></span><?php endforeach; ?><?php if($sr>0): ?><span style="padding:4px 10px;border-radius:6px;font-size:12px;font-weight:600;background:#f3f4f6;color:#6b7280">+<?= $sr ?> autres</span><?php endif; ?></div></div>
            <?php endif; ?>
            <div style="display:flex;gap:8px;flex-wrap:wrap;padding-top:12px;border-top:1px solid #f3f4f6">
                <a href="mailto:<?= htmlspecialchars($s['email']) ?>" style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:7px;background:#eff6ff;color:#1a4ba0;font-size:12px;font-weight:700;text-decoration:none;border:1px solid #bfdbfe">✉️ Envoyer un email</a>
                <button onclick="openMsgModal(<?= $s['etudiant_id']??0 ?>,'<?= addslashes(htmlspecialchars($s['nom'])) ?>')" style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:7px;background:#f0fdf4;color:#166534;font-size:12px;font-weight:700;border:1px solid #a7f3d0;cursor:pointer;font-family:'Segoe UI',sans-serif">💬 Message interne</button>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
        <script>function filterStagiaires(){const q=document.getElementById('searchStagiaire').value.toLowerCase();const cards=document.querySelectorAll('#stagCards .stag-card');let v=0;cards.forEach(c=>{const s=!q||c.dataset.search.includes(q);c.style.display=s?'':'none';if(s)v++;});document.getElementById('stagCount').textContent=v+' résultat'+(v>1?'s':'');}</script>
        <div id="msgModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:500;align-items:center;justify-content:center;padding:20px">
            <div style="background:white;border-radius:16px;width:100%;max-width:500px;box-shadow:0 20px 60px rgba(0,0,0,.2)">
                <div style="display:flex;justify-content:space-between;align-items:center;padding:18px 22px;border-bottom:1px solid #e5e7eb"><h3 style="font-size:17px;font-weight:700">💬 Envoyer un message</h3><button onclick="closeMsgModal()" style="width:32px;height:32px;border-radius:8px;background:#f3f4f6;border:none;cursor:pointer;font-size:16px;color:#6b7280">✕</button></div>
                <div style="padding:22px">
                    <div id="msgRecipient" style="background:#f0fdf4;border:1px solid #a7f3d0;border-radius:8px;padding:10px 14px;font-size:14px;font-weight:600;color:#166534;margin-bottom:16px"></div>
                    <form method="POST" id="msgForm"><input type="hidden" name="action" value="envoyer_message"><input type="hidden" name="destinataire_id" id="msgDestId"><label style="font-size:13px;font-weight:600;color:#374151;display:block;margin-bottom:6px">Message</label><textarea name="contenu" required placeholder="Votre message..." style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:8px;font-size:14px;min-height:100px;resize:vertical;outline:none;font-family:'Segoe UI',sans-serif"></textarea><div style="display:flex;gap:10px;justify-content:flex-end;margin-top:14px"><button type="button" onclick="closeMsgModal()" style="padding:9px 18px;border:1.5px solid #d1d5db;border-radius:7px;background:white;font-size:14px;cursor:pointer;color:#6b7280">Annuler</button><button type="submit" style="padding:9px 20px;background:#1a4ba0;color:white;border:none;border-radius:7px;font-size:14px;font-weight:700;cursor:pointer">📤 Envoyer</button></div></form>
                </div>
            </div>
        </div>
        <?php if (!empty($messages)): ?>
        <div style="margin-top:28px"><h3 style="font-size:16px;font-weight:700;margin-bottom:14px;padding-bottom:8px;border-bottom:2px solid #e5e7eb">📥 Messages reçus <span style="font-size:13px;font-weight:500;color:#6b7280">(<?= count($messages) ?>)</span></h3>
        <?php foreach ($messages as $msg): ?><div style="background:white;border-radius:10px;border:1px solid #e5e7eb;padding:14px 18px;margin-bottom:10px"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px"><span style="font-size:13px;font-weight:700;color:#1a4ba0">👤 <?= htmlspecialchars($msg['expediteur_nom']) ?></span><span style="font-size:11px;color:#9ca3af"><?= date('d/m/Y à H:i',strtotime($msg['created_at'])) ?></span></div><p style="font-size:14px;color:#374151;line-height:1.6"><?= nl2br(htmlspecialchars($msg['contenu'])) ?></p></div><?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>

    <?php elseif ($page === 'cursus'): ?>
        <?php
        $evals_stmt = $pdo->prepare("SELECT * FROM evaluations WHERE entreprise_id=?");
        $evals_stmt->execute([$user_id]);
        $evals = []; foreach ($evals_stmt->fetchAll(PDO::FETCH_ASSOC) as $ev) $evals[$ev['candidature_id']] = $ev;
        $nb_total=$nb_acceptes=$nb_attente=$nb_refuses=0;
        foreach ($cursus_candidatures as $r) { $nb_total++; match($r['statut']){'accepte'=>$nb_acceptes++,'refuse'=>$nb_refuses++,default=>$nb_attente++}; }
        $nb_evalues = count($evals);
        function apprec_style($val) { return match($val){'Excellent'=>['bg'=>'#dcfce7','color'=>'#166534','border'=>'#a7f3d0','icon'=>'🌟'],'Très Bien'=>['bg'=>'#dbeafe','color'=>'#1d4ed8','border'=>'#93c5fd','icon'=>'✅'],'Bien'=>['bg'=>'#eff6ff','color'=>'#1a4ba0','border'=>'#bfdbfe','icon'=>'👍'],'Passable'=>['bg'=>'#fef9c3','color'=>'#854d0e','border'=>'#fde047','icon'=>'⚠️'],'Insuffisant'=>['bg'=>'#fee2e2','color'=>'#991b1b','border'=>'#fca5a5','icon'=>'❌'],default=>['bg'=>'#f3f4f6','color'=>'#6b7280','border'=>'#e5e7eb','icon'=>'—']}; }
        $saved_id = intval($_GET['saved']??0);
        ?>
        <div class="eval-page-header"><h2>📊 Évaluation stagiaires</h2><p>Évaluez les performances de vos stagiaires sur les critères clés</p></div>
        <div class="eval-stats">
            <div class="eval-stat blue"><span class="n"><?= $nb_total ?></span><span class="l">Candidatures</span></div>
            <div class="eval-stat green"><span class="n"><?= $nb_acceptes ?></span><span class="l">Acceptés</span></div>
            <div class="eval-stat yellow"><span class="n"><?= $nb_attente ?></span><span class="l">En attente</span></div>
            <div class="eval-stat red"><span class="n"><?= $nb_refuses ?></span><span class="l">Refusés</span></div>
            <div class="eval-stat purple"><span class="n"><?= $nb_evalues ?></span><span class="l">Évalués</span></div>
        </div>
        <div class="eval-toolbar">
            <input type="text" id="searchEval" placeholder="🔍 Rechercher un stagiaire, offre..." oninput="filterEvalCards()">
            <select id="filterEvalStatut" onchange="filterEvalCards()"><option value="">Tous les statuts</option><option value="accepte">✅ Acceptés</option><option value="en_attente">⏳ En attente</option><option value="refuse">❌ Refusés</option></select>
            <select id="filterEvalNote" onchange="filterEvalCards()"><option value="">Toutes les évaluations</option><option value="evalue">✔ Déjà évalués</option><option value="non_evalue">○ Non évalués</option></select>
            <span class="eval-count" id="evalCount"><?= $nb_total ?> stagiaire<?= $nb_total>1?'s':'' ?></span>
        </div>
        <?php if (empty($cursus_candidatures)): ?><div style="background:white;border-radius:14px;border:1px solid #e5e7eb;padding:60px 20px;text-align:center"><div style="font-size:48px;margin-bottom:12px">📋</div><div style="font-size:16px;font-weight:700;color:#374151;margin-bottom:6px">Aucun stagiaire à évaluer</div><p style="font-size:13px;color:#9ca3af">Les candidatures reçues apparaîtront ici.</p></div><?php endif; ?>
        <div id="evalCards">
        <?php foreach ($cursus_candidatures as $row):
            $cid=$row['candidature_id']; $eval=$evals[$cid]??null; $est_evalue=$eval!==null;
            $panel_id='eval_panel_'.$cid;
            $sc=match($row['statut']){'accepte'=>'accepte','refuse'=>'refuse',default=>'en_attente'};
            $bc=match($row['statut']){'accepte'=>'badge-green','refuse'=>'badge-red',default=>'badge-yellow'};
            $bl=match($row['statut']){'accepte'=>'✔ Accepté','refuse'=>'✗ Refusé',default=>'⏳ En attente'};
            $prn=$row['etudiant_prenom']??''; $nom=$row['etudiant_nom'];
            $ini=mb_strtoupper(mb_substr($prn?:$nom,0,1).mb_substr($nom,strrpos($nom,' ')!==false?strrpos($nom,' ')+1:1,1));
            $crits=['ponctualite'=>['label'=>'Ponctualité','icon'=>'🕐'],'assiduite'=>['label'=>'Assiduité','icon'=>'📅'],'comportement'=>['label'=>'Comportement','icon'=>'🤝'],'competences_eval'=>['label'=>'Compétences','icon'=>'💡'],'initiative'=>['label'=>'Initiative','icon'=>'🚀']];
        ?>
        <div class="eval-card <?= $sc ?>" data-statut="<?= htmlspecialchars($row['statut']) ?>" data-evalue="<?= $est_evalue?'evalue':'non_evalue' ?>" data-search="<?= htmlspecialchars(strtolower($prn.' '.$nom.' '.($row['offre_titre']??''))) ?>">
            <div class="eval-card-header" onclick="toggleEvalPanel('<?= $panel_id ?>')">
                <div style="display:flex;align-items:center;gap:14px">
                    <div class="eval-avatar"><?= htmlspecialchars($ini) ?></div>
                    <div><div class="eval-name"><?= htmlspecialchars(trim($prn.' '.$nom)) ?></div><div class="eval-meta">📧 <?= htmlspecialchars($row['etudiant_email']) ?></div><div class="eval-offre-tag">🎯 <?= htmlspecialchars($row['offre_titre']) ?><?php if(!empty($row['lieu'])): ?> · 📍 <?= htmlspecialchars($row['lieu']) ?><?php endif; ?></div></div>
                </div>
                <div class="eval-header-right">
                    <span class="badge <?= $bc ?>"><?= $bl ?></span>
                    <?php if($est_evalue): ?><span class="badge-evalued">✔ Évalué</span><?php endif; ?>
                    <span style="font-size:11px;color:#9ca3af">Postulé le <?= date('d/m/Y',strtotime($row['created_at'])) ?></span>
                    <button class="eval-toggle-btn" type="button"><span id="arrow_<?= $panel_id ?>">▼</span> <?= $est_evalue?'Modifier':'Évaluer' ?></button>
                </div>
            </div>
            <?php if($est_evalue): ?>
            <div class="eval-summary">
                <?php foreach($crits as $k=>$info): $val=$eval[$k]??''; if(!$val)continue; $s=apprec_style($val); ?>
                <span class="eval-sum-chip" style="background:<?= $s['bg'] ?>;color:<?= $s['color'] ?>;border-color:<?= $s['border'] ?>"><?= $info['icon'] ?> <span class="eval-sum-label"><?= $info['label'] ?> :</span> <?= htmlspecialchars($val) ?></span>
                <?php endforeach; ?>
                <?php if(!empty($eval['note_generale'])): $s=apprec_style($eval['note_generale']); ?><span class="eval-sum-chip" style="background:<?= $s['bg'] ?>;color:<?= $s['color'] ?>;border-color:<?= $s['border'] ?>">⭐ <strong>Note générale :</strong> <?= htmlspecialchars($eval['note_generale']) ?></span><?php endif; ?>
                <?php if(!empty($eval['recommandation'])): ?><span class="eval-sum-chip" style="background:#f0fdf4;color:#166534;border-color:#a7f3d0">👍 <?= htmlspecialchars($eval['recommandation']) ?></span><?php endif; ?>
            </div>
            <?php endif; ?>
            <div class="eval-form-panel" id="<?= $panel_id ?>">
                <div class="eval-form-title" style="margin-top:16px">📝 Fiche d'évaluation — <?= htmlspecialchars(trim($prn.' '.$nom)) ?></div>
                <form method="POST" action="entreprise.php?page=cursus">
                    <input type="hidden" name="action" value="evaluer_stagiaire">
                    <input type="hidden" name="candidature_id" value="<?= $cid ?>">
                    <input type="hidden" name="etudiant_id" value="<?= $row['etudiant_id'] ?>">
                    <div class="eval-criteria-grid">
                    <?php foreach($crits as $key=>$info): $cv=$eval[$key]??''; ?>
                    <div class="eval-criterion">
                        <div class="eval-criterion-label"><?= $info['icon'] ?> <?= $info['label'] ?></div>
                        <div class="apprec-group">
                            <?php foreach(['Insuffisant','Passable','Bien','Très Bien','Excellent'] as $ap): $sc2=($cv===$ap)?'sel-'.str_replace(' ','-',$ap):''; ?>
                            <button type="button" class="apprec-btn <?= $sc2 ?>" data-val="<?= htmlspecialchars($ap) ?>" onclick="selectApprec(this,'<?= $key ?>_<?= $cid ?>')"><?= htmlspecialchars($ap) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" name="<?= $key ?>" id="<?= $key ?>_<?= $cid ?>" value="<?= htmlspecialchars($cv) ?>">
                    </div>
                    <?php endforeach; ?>
                    </div>
                    <div class="note-generale-section"><div class="ng-label">⭐ Note générale</div><div class="apprec-group-lg"><?php foreach(['Insuffisant','Passable','Bien','Très Bien','Excellent'] as $ap): $sc2=(($eval['note_generale']??'')===$ap)?'sel-'.str_replace(' ','-',$ap):''; ?><button type="button" class="apprec-btn-lg <?= $sc2 ?>" data-val="<?= htmlspecialchars($ap) ?>" onclick="selectApprec(this,'note_generale_<?= $cid ?>')"><?= htmlspecialchars($ap) ?></button><?php endforeach; ?></div><input type="hidden" name="note_generale" id="note_generale_<?= $cid ?>" value="<?= htmlspecialchars($eval['note_generale']??'') ?>"></div>
                    <div class="eval-comment-section"><label>💬 Commentaire général</label><textarea name="commentaire" placeholder="Observations, points forts, axes d'amélioration..."><?= htmlspecialchars($eval['commentaire']??'') ?></textarea></div>
                    <div class="recommandation-section"><div class="rec-label">👍 Recommanderiez-vous ce stagiaire ?</div><div class="rec-group"><?php foreach(['Oui, fortement','Oui, avec réserves','Non'] as $rec): $sel=(($eval['recommandation']??'')===$rec)?'sel':''; ?><button type="button" class="rec-btn <?= $sel ?>" data-val="<?= htmlspecialchars($rec) ?>" onclick="selectRec(this,'recommandation_<?= $cid ?>')"><?= htmlspecialchars($rec) ?></button><?php endforeach; ?></div><input type="hidden" name="recommandation" id="recommandation_<?= $cid ?>" value="<?= htmlspecialchars($eval['recommandation']??'') ?>"></div>
                    <div class="eval-form-footer"><button type="button" class="btn-cancel-eval" onclick="toggleEvalPanel('<?= $panel_id ?>')">Annuler</button><button type="submit" class="btn-save-eval">💾 <?= $est_evalue?'Mettre à jour':'Enregistrer l\'évaluation' ?></button></div>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
        <?php if($saved_id>0): ?><div class="toast-success" id="toastSuccess">✅ Évaluation enregistrée avec succès !</div><script>setTimeout(()=>{const t=document.getElementById('toastSuccess');if(t){t.style.transition='opacity .5s';t.style.opacity='0';}},3000);</script><?php endif; ?>
        <script>
        function toggleEvalPanel(id){const p=document.getElementById(id);const was=p.classList.contains('open');document.querySelectorAll('.eval-form-panel.open').forEach(x=>{x.classList.remove('open');const a=document.getElementById('arrow_'+x.id);if(a)a.textContent='▼';});if(!was){p.classList.add('open');const a=document.getElementById('arrow_'+id);if(a)a.textContent='▲';p.scrollIntoView({behavior:'smooth',block:'nearest'});}}
        function selectApprec(btn,hid){const g=btn.closest('.apprec-group,.apprec-group-lg');g.querySelectorAll('button').forEach(b=>{b.className=b.className.replace(/sel-\S+/g,'').trim();});btn.classList.add('sel-'+btn.dataset.val.replace(/ /g,'-'));document.getElementById(hid).value=btn.dataset.val;}
        function selectRec(btn,hid){btn.closest('.rec-group').querySelectorAll('button').forEach(b=>b.classList.remove('sel'));btn.classList.add('sel');document.getElementById(hid).value=btn.dataset.val;}
        function filterEvalCards(){const q=document.getElementById('searchEval').value.toLowerCase();const st=document.getElementById('filterEvalStatut').value;const nt=document.getElementById('filterEvalNote').value;const cards=document.querySelectorAll('#evalCards .eval-card');let v=0;cards.forEach(c=>{const s=(!q||c.dataset.search.includes(q))&&(!st||c.dataset.statut===st)&&(!nt||c.dataset.evalue===nt);c.style.display=s?'':'none';if(s)v++;});document.getElementById('evalCount').textContent=v+' stagiaire'+(v>1?'s':'');}
        </script>
    <?php endif; ?>

    </main>
</div>

<script>
function openMsgModal(destId,destNom){document.getElementById('msgDestId').value=destId;document.getElementById('msgRecipient').textContent='✉️ À : '+destNom;document.getElementById('msgModal').style.display='flex';document.body.style.overflow='hidden';}
function closeMsgModal(){document.getElementById('msgModal').style.display='none';document.body.style.overflow='';}
document.addEventListener('DOMContentLoaded',function(){const m=document.getElementById('msgModal');if(m)m.addEventListener('click',function(e){if(e.target===this)closeMsgModal();});});
</script>
</body>
</html>