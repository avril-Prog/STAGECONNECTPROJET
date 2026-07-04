<?php
// ══════════════════════════════════════════════════════════════════
// SECTION À INTÉGRER DANS entreprise.php
// Remplace le bloc : <?php elseif ($page === 'cursus'): ?>
// ══════════════════════════════════════════════════════════════════
//
// ÉTAPE 1 : Ajouter dans db.php la table évaluations (voir bas du fichier)
// ÉTAPE 2 : Remplacer le bloc elseif ($page === 'cursus') par ce code
// ══════════════════════════════════════════════════════════════════
?>

        <?php elseif ($page === 'cursus'): ?>

        <?php
        // ── Créer la table évaluations si elle n'existe pas ──
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS evaluations (
                id                  INT AUTO_INCREMENT PRIMARY KEY,
                candidature_id      INT NOT NULL UNIQUE,
                entreprise_id       INT NOT NULL,
                etudiant_id         INT NOT NULL,
                ponctualite         VARCHAR(20),
                assiduite           VARCHAR(20),
                comportement        VARCHAR(20),
                competences_eval    VARCHAR(20),
                initiative          VARCHAR(20),
                note_generale       VARCHAR(20),
                commentaire         TEXT,
                recommandation      VARCHAR(30),
                created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (candidature_id) REFERENCES candidatures(id) ON DELETE CASCADE,
                FOREIGN KEY (entreprise_id)  REFERENCES utilisateurs(id) ON DELETE CASCADE,
                FOREIGN KEY (etudiant_id)    REFERENCES utilisateurs(id) ON DELETE CASCADE
            )
        ");

        // ── Sauvegarder une évaluation ──
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'evaluer_stagiaire') {
            $cand_id      = intval($_POST['candidature_id']);
            $etu_id       = intval($_POST['etudiant_id']);
            $appreciations = ['Insuffisant','Passable','Bien','Très Bien','Excellent'];
            $recommandations = ['Oui, fortement','Oui, avec réserves','Non'];

            $ponctualite    = in_array($_POST['ponctualite']    ?? '', $appreciations) ? $_POST['ponctualite']    : null;
            $assiduite      = in_array($_POST['assiduite']      ?? '', $appreciations) ? $_POST['assiduite']      : null;
            $comportement   = in_array($_POST['comportement']   ?? '', $appreciations) ? $_POST['comportement']   : null;
            $competences_ev = in_array($_POST['competences_eval']?? '', $appreciations) ? $_POST['competences_eval']: null;
            $initiative     = in_array($_POST['initiative']     ?? '', $appreciations) ? $_POST['initiative']     : null;
            $note_generale  = in_array($_POST['note_generale']  ?? '', $appreciations) ? $_POST['note_generale']  : null;
            $commentaire    = trim($_POST['commentaire'] ?? '');
            $recommandation = in_array($_POST['recommandation'] ?? '', $recommandations) ? $_POST['recommandation'] : null;

            $stmt = $pdo->prepare("
                INSERT INTO evaluations
                    (candidature_id, entreprise_id, etudiant_id, ponctualite, assiduite,
                     comportement, competences_eval, initiative, note_generale, commentaire, recommandation)
                VALUES (?,?,?,?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE
                    ponctualite=VALUES(ponctualite), assiduite=VALUES(assiduite),
                    comportement=VALUES(comportement), competences_eval=VALUES(competences_eval),
                    initiative=VALUES(initiative), note_generale=VALUES(note_generale),
                    commentaire=VALUES(commentaire), recommandation=VALUES(recommandation),
                    updated_at=CURRENT_TIMESTAMP
            ");
            $stmt->execute([$cand_id, $user_id, $etu_id, $ponctualite, $assiduite,
                            $comportement, $competences_ev, $initiative, $note_generale,
                            $commentaire, $recommandation]);

            header("Location: entreprise.php?page=cursus&saved=" . $cand_id);
            exit;
        }

        // ── Récupérer les évaluations existantes (indexées par candidature_id) ──
        $evals_stmt = $pdo->prepare("SELECT * FROM evaluations WHERE entreprise_id = ?");
        $evals_stmt->execute([$user_id]);
        $evals_raw = $evals_stmt->fetchAll(PDO::FETCH_ASSOC);
        $evals = [];
        foreach ($evals_raw as $ev) {
            $evals[$ev['candidature_id']] = $ev;
        }

        // ── Stats ──
        $nb_total    = count($cursus_candidatures);
        $nb_acceptes = count(array_filter($cursus_candidatures, fn($r) => $r['statut'] === 'accepte'));
        $nb_attente  = count(array_filter($cursus_candidatures, fn($r) => $r['statut'] === 'en_attente'));
        $nb_refuses  = count(array_filter($cursus_candidatures, fn($r) => $r['statut'] === 'refuse'));
        $nb_evalues  = count($evals);

        // Couleur et icône par appréciation
        function apprec_style($val) {
            return match($val) {
                'Excellent'  => ['bg'=>'#dcfce7','color'=>'#166534','border'=>'#a7f3d0','icon'=>'🌟'],
                'Très Bien'  => ['bg'=>'#dbeafe','color'=>'#1d4ed8','border'=>'#93c5fd','icon'=>'✅'],
                'Bien'       => ['bg'=>'#eff6ff','color'=>'#1a4ba0','border'=>'#bfdbfe','icon'=>'👍'],
                'Passable'   => ['bg'=>'#fef9c3','color'=>'#854d0e','border'=>'#fde047','icon'=>'⚠️'],
                'Insuffisant'=> ['bg'=>'#fee2e2','color'=>'#991b1b','border'=>'#fca5a5','icon'=>'❌'],
                default      => ['bg'=>'#f3f4f6','color'=>'#6b7280','border'=>'#e5e7eb','icon'=>'—'],
            };
        }
        $saved_id = intval($_GET['saved'] ?? 0);
        ?>

        <!-- CSS spécifique évaluation -->
        <style>
        .eval-page-header { margin-bottom: 24px; }
        .eval-page-header h2 { font-size: 24px; font-weight: 800; color: #111827; margin-bottom: 4px; }
        .eval-page-header p  { font-size: 14px; color: #6b7280; }

        .eval-stats { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 24px; }
        .eval-stat  { background: white; border: 1px solid #e5e7eb; border-radius: 12px; padding: 14px 18px; min-width: 110px; display: flex; flex-direction: column; gap: 3px; }
        .eval-stat .n  { font-size: 26px; font-weight: 800; line-height: 1; }
        .eval-stat .l  { font-size: 11px; color: #6b7280; font-weight: 500; }
        .eval-stat.blue   .n { color: #1d4ed8; }
        .eval-stat.green  .n { color: #166534; }
        .eval-stat.yellow .n { color: #854d0e; }
        .eval-stat.red    .n { color: #991b1b; }
        .eval-stat.purple .n { color: #6d28d9; }

        .eval-toolbar { background: white; border: 1px solid #e5e7eb; border-radius: 10px; padding: 14px 18px; margin-bottom: 20px; display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        .eval-toolbar input, .eval-toolbar select { padding: 8px 12px; border: 1.5px solid #e5e7eb; border-radius: 7px; font-size: 13px; outline: none; font-family: 'Segoe UI', sans-serif; }
        .eval-toolbar input { flex: 1; min-width: 180px; }
        .eval-toolbar input:focus, .eval-toolbar select:focus { border-color: #1a4ba0; }
        .eval-count { font-size: 13px; color: #6b7280; white-space: nowrap; margin-left: auto; }

        /* Carte stagiaire */
        .eval-card { background: white; border-radius: 14px; border: 1px solid #e5e7eb; margin-bottom: 16px; overflow: hidden; transition: box-shadow 0.2s; }
        .eval-card:hover { box-shadow: 0 6px 24px rgba(0,0,0,0.08); }
        .eval-card.accepte { border-left: 5px solid #16a34a; }
        .eval-card.en_attente { border-left: 5px solid #d97706; }
        .eval-card.refuse { border-left: 5px solid #dc2626; }

        .eval-card-header { padding: 18px 22px; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; cursor: pointer; user-select: none; }
        .eval-card-header:hover { background: #fafafa; }

        .eval-avatar { width: 50px; height: 50px; border-radius: 50%; background: linear-gradient(135deg,#1a4ba0,#3b82f6); display: flex; align-items: center; justify-content: center; font-size: 18px; font-weight: 800; color: white; flex-shrink: 0; }
        .eval-name { font-size: 16px; font-weight: 700; color: #111827; margin-bottom: 2px; }
        .eval-meta { font-size: 13px; color: #6b7280; }
        .eval-offre-tag { display: inline-flex; align-items: center; gap: 5px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 6px; padding: 3px 10px; font-size: 12px; font-weight: 600; color: #1d4ed8; margin-top: 5px; }
        .eval-header-right { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; }
        .eval-toggle-btn { font-size: 12px; color: #6b7280; display: flex; align-items: center; gap: 4px; padding: 4px 10px; border-radius: 6px; background: #f3f4f6; border: 1px solid #e5e7eb; cursor: pointer; font-family: 'Segoe UI',sans-serif; transition: background 0.15s; }
        .eval-toggle-btn:hover { background: #e5e7eb; }

        /* Résumé des notes déjà saisies */
        .eval-summary { display: flex; flex-wrap: wrap; gap: 6px; padding: 0 22px 14px; }
        .eval-sum-chip { display: inline-flex; align-items: center; gap: 4px; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; border: 1px solid; }
        .eval-sum-label { font-size: 10px; color: #9ca3af; margin-right: 2px; }

        /* Formulaire d'évaluation */
        .eval-form-panel { display: none; border-top: 1px solid #e5e7eb; padding: 24px 22px; background: #fafbff; }
        .eval-form-panel.open { display: block; }
        .eval-form-title { font-size: 15px; font-weight: 700; color: #1a4ba0; margin-bottom: 18px; display: flex; align-items: center; gap: 8px; padding-bottom: 12px; border-bottom: 1.5px solid #dbeafe; }

        .eval-criteria-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 16px; margin-bottom: 20px; }
        .eval-criterion { background: white; border: 1.5px solid #e5e7eb; border-radius: 10px; padding: 14px 16px; transition: border-color 0.15s; }
        .eval-criterion:focus-within { border-color: #1a4ba0; box-shadow: 0 0 0 3px rgba(26,75,160,0.06); }
        .eval-criterion-label { font-size: 12px; font-weight: 700; color: #374151; margin-bottom: 10px; display: flex; align-items: center; gap: 6px; }

        /* Boutons appréciation */
        .apprec-group { display: flex; flex-wrap: wrap; gap: 5px; }
        .apprec-btn { padding: 5px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; cursor: pointer; border: 1.5px solid #e5e7eb; background: #f9fafb; color: #6b7280; transition: all 0.15s; font-family: 'Segoe UI', sans-serif; }
        .apprec-btn:hover { border-color: #1a4ba0; color: #1a4ba0; background: #eff6ff; }
        .apprec-btn.sel-Insuffisant { background: #fee2e2; color: #991b1b; border-color: #fca5a5; }
        .apprec-btn.sel-Passable    { background: #fef9c3; color: #854d0e; border-color: #fde047; }
        .apprec-btn.sel-Bien        { background: #eff6ff; color: #1a4ba0; border-color: #bfdbfe; }
        .apprec-btn.sel-Tres-Bien   { background: #dbeafe; color: #1d4ed8; border-color: #93c5fd; }
        .apprec-btn.sel-Excellent   { background: #dcfce7; color: #166534; border-color: #a7f3d0; }

        /* Note générale large */
        .note-generale-section { background: white; border: 1.5px solid #e5e7eb; border-radius: 10px; padding: 16px 18px; margin-bottom: 16px; }
        .note-generale-section .ng-label { font-size: 13px; font-weight: 700; color: #374151; margin-bottom: 10px; display: flex; align-items: center; gap: 6px; }
        .apprec-group-lg { display: flex; flex-wrap: wrap; gap: 8px; }
        .apprec-btn-lg { padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 700; cursor: pointer; border: 1.5px solid #e5e7eb; background: #f9fafb; color: #6b7280; transition: all 0.15s; font-family: 'Segoe UI', sans-serif; }
        .apprec-btn-lg:hover { border-color: #1a4ba0; background: #eff6ff; color: #1a4ba0; }
        .apprec-btn-lg.sel-Insuffisant { background: #fee2e2; color: #991b1b; border-color: #fca5a5; }
        .apprec-btn-lg.sel-Passable    { background: #fef9c3; color: #854d0e; border-color: #fde047; }
        .apprec-btn-lg.sel-Bien        { background: #eff6ff; color: #1a4ba0; border-color: #bfdbfe; }
        .apprec-btn-lg.sel-Tres-Bien   { background: #dbeafe; color: #1d4ed8; border-color: #93c5fd; }
        .apprec-btn-lg.sel-Excellent   { background: #dcfce7; color: #166534; border-color: #a7f3d0; }

        /* Commentaire */
        .eval-comment-section { margin-bottom: 16px; }
        .eval-comment-section label { font-size: 13px; font-weight: 700; color: #374151; display: flex; align-items: center; gap: 6px; margin-bottom: 8px; }
        .eval-comment-section textarea { width: 100%; padding: 10px 14px; border: 1.5px solid #e5e7eb; border-radius: 8px; font-size: 13px; min-height: 90px; resize: vertical; outline: none; font-family: 'Segoe UI', sans-serif; }
        .eval-comment-section textarea:focus { border-color: #1a4ba0; box-shadow: 0 0 0 3px rgba(26,75,160,0.06); }

        /* Recommandation */
        .recommandation-section { background: white; border: 1.5px solid #e5e7eb; border-radius: 10px; padding: 16px 18px; margin-bottom: 20px; }
        .recommandation-section .rec-label { font-size: 13px; font-weight: 700; color: #374151; margin-bottom: 10px; display: flex; align-items: center; gap: 6px; }
        .rec-group { display: flex; flex-wrap: wrap; gap: 8px; }
        .rec-btn { padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; border: 1.5px solid #e5e7eb; background: #f9fafb; color: #6b7280; transition: all 0.15s; font-family: 'Segoe UI', sans-serif; }
        .rec-btn:hover { border-color: #1a4ba0; background: #eff6ff; color: #1a4ba0; }
        .rec-btn.sel { background: #1a4ba0; color: white; border-color: #1a4ba0; }

        /* Footer formulaire */
        .eval-form-footer { display: flex; justify-content: flex-end; gap: 10px; padding-top: 16px; border-top: 1px solid #e5e7eb; }
        .btn-cancel-eval { padding: 9px 18px; border: 1.5px solid #d1d5db; border-radius: 7px; background: white; font-size: 13px; color: #6b7280; cursor: pointer; font-family: 'Segoe UI', sans-serif; }
        .btn-save-eval { padding: 9px 22px; background: #1a4ba0; color: white; border: none; border-radius: 7px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: 'Segoe UI', sans-serif; display: flex; align-items: center; gap: 6px; }
        .btn-save-eval:hover { background: #163d84; }

        /* Badge "Évalué" */
        .badge-evalued { display: inline-flex; align-items: center; gap: 4px; background: #f0fdf4; border: 1px solid #a7f3d0; border-radius: 20px; padding: 3px 10px; font-size: 11px; font-weight: 700; color: #166534; }

        /* Toast succès */
        .toast-success { position: fixed; bottom: 24px; right: 24px; background: #166534; color: white; padding: 12px 20px; border-radius: 10px; font-size: 14px; font-weight: 600; box-shadow: 0 8px 24px rgba(0,0,0,0.2); z-index: 999; display: flex; align-items: center; gap: 8px; animation: slideUp 0.3s ease; }
        @keyframes slideUp { from { opacity:0; transform: translateY(20px); } to { opacity:1; transform: translateY(0); } }

        @media (max-width: 600px) {
            .eval-criteria-grid { grid-template-columns: 1fr; }
        }
        </style>

        <!-- En-tête -->
        <div class="eval-page-header">
            <h2>📊 Évaluation stagiaires</h2>
            <p>Évaluez les performances de vos stagiaires sur les critères clés</p>
        </div>

        <!-- Statistiques -->
        <div class="eval-stats">
            <div class="eval-stat blue">
                <span class="n"><?= $nb_total ?></span>
                <span class="l">Candidatures</span>
            </div>
            <div class="eval-stat green">
                <span class="n"><?= $nb_acceptes ?></span>
                <span class="l">Acceptés</span>
            </div>
            <div class="eval-stat yellow">
                <span class="n"><?= $nb_attente ?></span>
                <span class="l">En attente</span>
            </div>
            <div class="eval-stat red">
                <span class="n"><?= $nb_refuses ?></span>
                <span class="l">Refusés</span>
            </div>
            <div class="eval-stat purple">
                <span class="n"><?= $nb_evalues ?></span>
                <span class="l">Évalués</span>
            </div>
        </div>

        <!-- Barre de recherche / filtre -->
        <div class="eval-toolbar">
            <input type="text" id="searchEval" placeholder="🔍 Rechercher un stagiaire, offre..." oninput="filterEvalCards()">
            <select id="filterEvalStatut" onchange="filterEvalCards()">
                <option value="">Tous les statuts</option>
                <option value="accepte">✅ Acceptés</option>
                <option value="en_attente">⏳ En attente</option>
                <option value="refuse">❌ Refusés</option>
            </select>
            <select id="filterEvalNote" onchange="filterEvalCards()">
                <option value="">Toutes les évaluations</option>
                <option value="evalue">✔ Déjà évalués</option>
                <option value="non_evalue">○ Non évalués</option>
            </select>
            <span class="eval-count" id="evalCount"><?= $nb_total ?> stagiaire<?= $nb_total > 1 ? 's' : '' ?></span>
        </div>

        <?php if (empty($cursus_candidatures)): ?>
        <div style="background:white;border-radius:14px;border:1px solid #e5e7eb;padding:60px 20px;text-align:center">
            <div style="font-size:48px;margin-bottom:12px">📋</div>
            <div style="font-size:16px;font-weight:700;color:#374151;margin-bottom:6px">Aucun stagiaire à évaluer</div>
            <p style="font-size:13px;color:#9ca3af">Les candidatures reçues apparaîtront ici.</p>
        </div>
        <?php endif; ?>

        <!-- Cartes évaluation -->
        <div id="evalCards">
        <?php foreach ($cursus_candidatures as $row):
            $cid      = $row['candidature_id'];
            $eval     = $evals[$cid] ?? null;
            $est_evalue = $eval !== null;
            $panel_id = 'eval_panel_' . $cid;

            $statut_class = match($row['statut']) {
                'accepte'   => 'accepte',
                'refuse'    => 'refuse',
                default     => 'en_attente'
            };
            $badge_class = match($row['statut']) {
                'accepte' => 'badge-green',
                'refuse'  => 'badge-red',
                default   => 'badge-yellow'
            };
            $badge_label = match($row['statut']) {
                'accepte' => '✔ Accepté',
                'refuse'  => '✗ Refusé',
                default   => '⏳ En attente'
            };

            $prenom = $row['etudiant_prenom'] ?? '';
            $nom    = $row['etudiant_nom'];
            $initiales = mb_strtoupper(mb_substr($prenom ?: $nom, 0, 1) . mb_substr($nom, strrpos($nom,' ')!==false ? strrpos($nom,' ')+1 : 1, 1));

            $criteres = [
                'ponctualite'     => ['label' => 'Ponctualité',  'icon' => '🕐'],
                'assiduite'       => ['label' => 'Assiduité',    'icon' => '📅'],
                'comportement'    => ['label' => 'Comportement', 'icon' => '🤝'],
                'competences_eval'=> ['label' => 'Compétences',  'icon' => '💡'],
                'initiative'      => ['label' => 'Initiative',   'icon' => '🚀'],
            ];
        ?>
        <div class="eval-card <?= $statut_class ?>"
             data-statut="<?= htmlspecialchars($row['statut']) ?>"
             data-evalue="<?= $est_evalue ? 'evalue' : 'non_evalue' ?>"
             data-search="<?= htmlspecialchars(strtolower($prenom.' '.$nom.' '.($row['offre_titre'] ?? ''))) ?>">

            <!-- En-tête cliquable -->
            <div class="eval-card-header" onclick="toggleEvalPanel('<?= $panel_id ?>')">
                <div style="display:flex;align-items:center;gap:14px">
                    <div class="eval-avatar"><?= htmlspecialchars($initiales) ?></div>
                    <div>
                        <div class="eval-name"><?= htmlspecialchars(trim($prenom.' '.$nom)) ?></div>
                        <div class="eval-meta">📧 <?= htmlspecialchars($row['etudiant_email']) ?></div>
                        <div class="eval-offre-tag">🎯 <?= htmlspecialchars($row['offre_titre']) ?><?php if (!empty($row['lieu'])): ?> &nbsp;·&nbsp; 📍 <?= htmlspecialchars($row['lieu']) ?><?php endif; ?></div>
                    </div>
                </div>
                <div class="eval-header-right">
                    <span class="badge <?= $badge_class ?>"><?= $badge_label ?></span>
                    <?php if ($est_evalue): ?>
                    <span class="badge-evalued">✔ Évalué</span>
                    <?php endif; ?>
                    <span style="font-size:11px;color:#9ca3af">Postulé le <?= date('d/m/Y', strtotime($row['created_at'])) ?></span>
                    <button class="eval-toggle-btn" type="button">
                        <span id="arrow_<?= $panel_id ?>">▼</span>
                        <?= $est_evalue ? 'Modifier l\'évaluation' : 'Évaluer' ?>
                    </button>
                </div>
            </div>

            <!-- Résumé rapide si déjà évalué -->
            <?php if ($est_evalue): ?>
            <div class="eval-summary">
                <?php foreach ($criteres as $key => $info):
                    $val = $eval[$key] ?? '';
                    if (!$val) continue;
                    $s = apprec_style($val);
                ?>
                <span class="eval-sum-chip" style="background:<?= $s['bg'] ?>;color:<?= $s['color'] ?>;border-color:<?= $s['border'] ?>">
                    <?= $info['icon'] ?> <span class="eval-sum-label"><?= $info['label'] ?> :</span> <?= htmlspecialchars($val) ?>
                </span>
                <?php endforeach; ?>
                <?php if (!empty($eval['note_generale'])):
                    $s = apprec_style($eval['note_generale']);
                ?>
                <span class="eval-sum-chip" style="background:<?= $s['bg'] ?>;color:<?= $s['color'] ?>;border-color:<?= $s['border'] ?>;font-size:12px">
                    ⭐ <strong>Note générale :</strong> <?= htmlspecialchars($eval['note_generale']) ?>
                </span>
                <?php endif; ?>
                <?php if (!empty($eval['recommandation'])): ?>
                <span class="eval-sum-chip" style="background:#f0fdf4;color:#166534;border-color:#a7f3d0">
                    👍 Recommandation : <?= htmlspecialchars($eval['recommandation']) ?>
                </span>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Formulaire d'évaluation -->
            <div class="eval-form-panel" id="<?= $panel_id ?>">
                <div class="eval-form-title">
                    📝 Fiche d'évaluation — <?= htmlspecialchars(trim($prenom.' '.$nom)) ?>
                </div>

                <form method="POST" action="entreprise.php?page=cursus">
                    <input type="hidden" name="action" value="evaluer_stagiaire">
                    <input type="hidden" name="candidature_id" value="<?= $cid ?>">
                    <input type="hidden" name="etudiant_id" value="<?= $row['etudiant_id'] ?>">

                    <!-- Critères -->
                    <div class="eval-criteria-grid">
                    <?php foreach ($criteres as $key => $info):
                        $current_val = $eval[$key] ?? '';
                    ?>
                    <div class="eval-criterion">
                        <div class="eval-criterion-label"><?= $info['icon'] ?> <?= $info['label'] ?></div>
                        <div class="apprec-group">
                            <?php foreach (['Insuffisant','Passable','Bien','Très Bien','Excellent'] as $appr):
                                $sel_class = ($current_val === $appr) ? 'sel-'.str_replace(' ','-',$appr) : '';
                            ?>
                            <button type="button"
                                    class="apprec-btn <?= $sel_class ?>"
                                    data-field="<?= $key ?>"
                                    data-val="<?= htmlspecialchars($appr) ?>"
                                    onclick="selectApprec(this, '<?= $key ?>_<?= $cid ?>')">
                                <?= htmlspecialchars($appr) ?>
                            </button>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" name="<?= $key ?>" id="<?= $key ?>_<?= $cid ?>" value="<?= htmlspecialchars($current_val) ?>">
                    </div>
                    <?php endforeach; ?>
                    </div>

                    <!-- Note générale -->
                    <div class="note-generale-section">
                        <div class="ng-label">⭐ Note générale</div>
                        <div class="apprec-group-lg">
                            <?php foreach (['Insuffisant','Passable','Bien','Très Bien','Excellent'] as $appr):
                                $sel_class = (($eval['note_generale'] ?? '') === $appr) ? 'sel-'.str_replace(' ','-',$appr) : '';
                            ?>
                            <button type="button"
                                    class="apprec-btn-lg <?= $sel_class ?>"
                                    data-val="<?= htmlspecialchars($appr) ?>"
                                    onclick="selectApprec(this, 'note_generale_<?= $cid ?>')">
                                <?= htmlspecialchars($appr) ?>
                            </button>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" name="note_generale" id="note_generale_<?= $cid ?>" value="<?= htmlspecialchars($eval['note_generale'] ?? '') ?>">
                    </div>

                    <!-- Commentaire -->
                    <div class="eval-comment-section">
                        <label>💬 Commentaire général</label>
                        <textarea name="commentaire" placeholder="Observations, points forts, axes d'amélioration..."><?= htmlspecialchars($eval['commentaire'] ?? '') ?></textarea>
                    </div>

                    <!-- Recommandation -->
                    <div class="recommandation-section">
                        <div class="rec-label">👍 Recommanderiez-vous ce stagiaire ?</div>
                        <div class="rec-group">
                            <?php foreach (['Oui, fortement','Oui, avec réserves','Non'] as $rec):
                                $sel = (($eval['recommandation'] ?? '') === $rec) ? 'sel' : '';
                            ?>
                            <button type="button"
                                    class="rec-btn <?= $sel ?>"
                                    data-val="<?= htmlspecialchars($rec) ?>"
                                    onclick="selectRec(this, 'recommandation_<?= $cid ?>')">
                                <?= htmlspecialchars($rec) ?>
                            </button>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" name="recommandation" id="recommandation_<?= $cid ?>" value="<?= htmlspecialchars($eval['recommandation'] ?? '') ?>">
                    </div>

                    <!-- Footer -->
                    <div class="eval-form-footer">
                        <button type="button" class="btn-cancel-eval" onclick="toggleEvalPanel('<?= $panel_id ?>')">Annuler</button>
                        <button type="submit" class="btn-save-eval">
                            💾 <?= $est_evalue ? 'Mettre à jour' : 'Enregistrer l\'évaluation' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
        </div><!-- #evalCards -->

        <!-- Toast succès -->
        <?php if ($saved_id > 0): ?>
        <div class="toast-success" id="toastSuccess">✅ Évaluation enregistrée avec succès !</div>
        <script>setTimeout(()=>{ const t=document.getElementById('toastSuccess'); if(t) t.style.opacity='0'; }, 3000);</script>
        <?php endif; ?>

        <script>
        // Ouvrir/fermer le panneau
        function toggleEvalPanel(id) {
            const panel = document.getElementById(id);
            const wasOpen = panel.classList.contains('open');
            document.querySelectorAll('.eval-form-panel.open').forEach(p => {
                p.classList.remove('open');
                const arrow = document.getElementById('arrow_' + p.id);
                if (arrow) arrow.textContent = '▼';
            });
            if (!wasOpen) {
                panel.classList.add('open');
                const arrow = document.getElementById('arrow_' + id);
                if (arrow) arrow.textContent = '▲';
                panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }

        // Sélectionner une appréciation (critères)
        function selectApprec(btn, hiddenId) {
            const group = btn.closest('.apprec-group, .apprec-group-lg');
            group.querySelectorAll('button').forEach(b => {
                b.className = b.className.replace(/sel-\S+/g, '').trim();
            });
            const val = btn.dataset.val;
            const cls = 'sel-' + val.replace(/ /g, '-');
            btn.classList.add(cls);
            document.getElementById(hiddenId).value = val;
        }

        // Sélectionner une recommandation
        function selectRec(btn, hiddenId) {
            const group = btn.closest('.rec-group');
            group.querySelectorAll('button').forEach(b => b.classList.remove('sel'));
            btn.classList.add('sel');
            document.getElementById(hiddenId).value = btn.dataset.val;
        }

        // Filtres
        function filterEvalCards() {
            const q      = document.getElementById('searchEval').value.toLowerCase();
            const statut = document.getElementById('filterEvalStatut').value;
            const note   = document.getElementById('filterEvalNote').value;
            const cards  = document.querySelectorAll('#evalCards .eval-card');
            let visible  = 0;

            cards.forEach(card => {
                const matchQ = !q      || card.dataset.search.includes(q);
                const matchS = !statut || card.dataset.statut === statut;
                const matchN = !note   || card.dataset.evalue === note;
                const show   = matchQ && matchS && matchN;
                card.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            document.getElementById('evalCount').textContent =
                visible + ' stagiaire' + (visible > 1 ? 's' : '');
        }

        // Auto-ouvrir le panel si sauvegarde réussie
        <?php if ($saved_id > 0): ?>
        // panel fermé après sauvegarde — on ne ré-ouvre pas
        <?php endif; ?>
        </script>