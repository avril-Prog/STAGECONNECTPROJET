<?php
// etudiant/messagerie.php
require_once '../includes/header.php';
requireRole('etudiant');

$uid = $_SESSION['user_id'];
$msg_succes = '';

// Envoyer un message
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['envoyer'])) {
    $dest_id = (int)$_POST['destinataire_id'];
    $contenu = mysqli_real_escape_string($conn, clean($_POST['contenu'] ?? ''));
    if ($dest_id && $contenu) {
        mysqli_query($conn, "INSERT INTO messages (expediteur_id,destinataire_id,contenu) VALUES ($uid,$dest_id,'$contenu')");
        addNotification($conn, $dest_id, "Nouveau message de {$_SESSION['prenom']} {$_SESSION['nom']}", "/stageconnect/entreprise/messagerie.php");
        $msg_succes = "Message envoyé.";
    }
}

// Conversation sélectionnée
$conv_id = (int)($_GET['conv'] ?? 0);
if ($conv_id) {
    // Marquer comme lus
    mysqli_query($conn, "UPDATE messages SET lu=1 WHERE expediteur_id=$conv_id AND destinataire_id=$uid");
    $messages_conv = mysqli_query($conn,
        "SELECT m.*, u.nom, u.prenom FROM messages m
         JOIN utilisateurs u ON m.expediteur_id=u.id
         WHERE (expediteur_id=$uid AND destinataire_id=$conv_id)
            OR (expediteur_id=$conv_id AND destinataire_id=$uid)
         ORDER BY date_envoi ASC");
    $interlocuteur = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM utilisateurs WHERE id=$conv_id"));
}

// Listes des conversations
$convs = mysqli_query($conn,
    "SELECT DISTINCT
       IF(expediteur_id=$uid, destinataire_id, expediteur_id) AS autre_id,
       MAX(date_envoi) AS derniere,
       SUM(lu=0 AND destinataire_id=$uid) AS nb_non_lus
     FROM messages
     WHERE expediteur_id=$uid OR destinataire_id=$uid
     GROUP BY autre_id ORDER BY derniere DESC");

// Entreprises disponibles pour nouveau message
$entreprises = mysqli_query($conn, "SELECT u.id, u.nom, u.prenom, e.nom_entreprise FROM utilisateurs u JOIN entreprises e ON u.id=e.user_id WHERE u.actif=1");
?>
<h2 style="margin-bottom:1.5rem;">Messagerie</h2>
<?php if ($msg_succes): ?><div class="alert alert-success"><?= $msg_succes ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:260px 1fr;gap:1.5rem;min-height:400px;">
    <!-- Liste conversations -->
    <div class="card" style="padding:0;">
        <div style="padding:1rem;border-bottom:1px solid #e2e8f0;font-weight:600;">Conversations</div>
        <ul class="msg-list" style="max-height:420px;overflow-y:auto;">
        <?php while ($cv = mysqli_fetch_assoc($convs)):
            $other = mysqli_fetch_assoc(mysqli_query($conn, "SELECT u.*, e.nom_entreprise FROM utilisateurs u LEFT JOIN entreprises e ON u.id=e.user_id WHERE u.id={$cv['autre_id']}"));
        ?>
            <li class="msg-item <?= $cv['nb_non_lus']>0?'unread':'' ?>" style="cursor:pointer;" onclick="location.href='messagerie.php?conv=<?= $cv['autre_id'] ?>'">
                <div class="msg-avatar"><?= strtoupper(substr($other['prenom'],0,1)) ?></div>
                <div>
                    <strong style="font-size:0.88rem;"><?= clean($other['nom_entreprise'] ?? ($other['prenom'].' '.$other['nom'])) ?></strong>
                    <?php if ($cv['nb_non_lus']>0): ?>
                        <span class="badge"><?= $cv['nb_non_lus'] ?></span>
                    <?php endif; ?>
                    <br><small style="color:#94a3b8;"><?= date('d/m H:i', strtotime($cv['derniere'])) ?></small>
                </div>
            </li>
        <?php endwhile; ?>
        </ul>
    </div>

    <!-- Zone conversation -->
    <div class="card">
    <?php if ($conv_id && $interlocuteur): ?>
        <h3 style="margin-bottom:1rem;"><?= clean($interlocuteur['prenom'].' '.$interlocuteur['nom']) ?></h3>
        <div style="max-height:320px;overflow-y:auto;margin-bottom:1rem;display:flex;flex-direction:column;gap:8px;">
        <?php while ($m = mysqli_fetch_assoc($messages_conv)):
            $mine = $m['expediteur_id'] == $uid;
        ?>
            <div style="display:flex;<?= $mine?'justify-content:flex-end':'' ?>">
                <div class="msg-bubble <?= $mine?'msg-mine':'' ?>">
                    <?= nl2br(clean($m['contenu'])) ?>
                    <br><small style="font-size:0.72rem;opacity:0.7;"><?= date('d/m H:i', strtotime($m['date_envoi'])) ?></small>
                </div>
            </div>
        <?php endwhile; ?>
        </div>
        <form method="POST" style="display:flex;gap:0.5rem;">
            <input type="hidden" name="destinataire_id" value="<?= $conv_id ?>">
            <input type="text" name="contenu" placeholder="Votre message..." required style="flex:1;padding:8px 12px;border:1px solid #e2e8f0;border-radius:8px;">
            <button type="submit" name="envoyer" class="btn-primary btn">Envoyer</button>
        </form>
    <?php else: ?>
        <h3>Nouveau message</h3>
        <form method="POST" style="margin-top:1rem;">
            <div class="form-group">
                <label>Destinataire(entreprise)</label>
                <select name="destinataire_id">
                    <?php while ($e = mysqli_fetch_assoc($entreprises)): ?>
                    <option value="<?= $e['id'] ?>"><?= clean($e['nom_entreprise']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Message</label>
                <textarea name="contenu" maxlength="1000" required placeholder="Votre message..."></textarea>
            </div>
            <button type="submit" name="envoyer" class="btn-primary btn">Envoyer</button>
        </form>
    <?php endif; ?>
    </div>
</div>
<?php require_once '../includes/footer.php'; ?>