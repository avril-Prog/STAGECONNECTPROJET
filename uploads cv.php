<?php
/**
 * upload_document.php
 * Gère l'upload des documents (CV, relevés) depuis la bibliothèque étudiant.
 * Appelé en POST depuis etudiant.php (page cursus).
 */
require_once 'db.php';
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'etudiant') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Non autorisé']);
    exit;
}

$user_id  = $_SESSION['user_id'];
$type_doc = $_POST['type_doc'] ?? '';
$valid_types = ['cv','releve_licence','releve_master','releve_doctorat','autre'];

if (!in_array($type_doc, $valid_types)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Type de document invalide']);
    exit;
}

if (empty($_FILES['fichier']['name'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Aucun fichier reçu']);
    exit;
}

$file      = $_FILES['fichier'];
$ext       = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$allowed   = ['pdf','doc','docx'];
$max_size  = 5 * 1024 * 1024; // 5 Mo

if (!in_array($ext, $allowed)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Format non autorisé (PDF, DOC, DOCX uniquement)']);
    exit;
}

if ($file['size'] > $max_size) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Fichier trop lourd (max 5 Mo)']);
    exit;
}

$upload_dir = __DIR__ . '/uploads/';
if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

// Nom unique
$safe_type = str_replace('_', '-', $type_doc);
$filename  = $safe_type . '_' . $user_id . '_' . time() . '.' . $ext;
$dest_path = $upload_dir . $filename;
$rel_path  = 'uploads/' . $filename;
$taille_ko = round($file['size'] / 1024);

if (!move_uploaded_file($file['tmp_name'], $dest_path)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Erreur lors du déplacement du fichier']);
    exit;
}

// Supprimer l'ancien document du même type pour cet étudiant (garder 1 par type)
$old = $pdo->prepare("SELECT chemin FROM documents_bibliotheque WHERE etudiant_id=? AND type_doc=?");
$old->execute([$user_id, $type_doc]);
$old_row = $old->fetch(PDO::FETCH_ASSOC);
if ($old_row && file_exists(__DIR__ . '/' . $old_row['chemin'])) {
    @unlink(__DIR__ . '/' . $old_row['chemin']);
}

$del = $pdo->prepare("DELETE FROM documents_bibliotheque WHERE etudiant_id=? AND type_doc=?");
$del->execute([$user_id, $type_doc]);

// Insérer le nouveau
$ins = $pdo->prepare("
    INSERT INTO documents_bibliotheque (etudiant_id, type_doc, nom_fichier, chemin, taille_ko)
    VALUES (?,?,?,?,?)
");
$ins->execute([$user_id, $type_doc, $file['name'], $rel_path, $taille_ko]);

// Mettre à jour le chemin dans cursus selon le type
try {
    $col_map = [
        'cv'               => 'cv_pdf_path',
        'releve_licence'   => 'releve_licence_path',
        'releve_master'    => 'releve_master_path',
        'releve_doctorat'  => 'releve_doctorat_path',
    ];
    if (isset($col_map[$type_doc])) {
        $col = $col_map[$type_doc];
        $chk = $pdo->prepare("SELECT id FROM cursus WHERE etudiant_id=?");
        $chk->execute([$user_id]);
        if ($chk->fetch()) {
            $pdo->prepare("UPDATE cursus SET `$col`=? WHERE etudiant_id=?")->execute([$rel_path, $user_id]);
        }
    }
} catch (PDOException $e) {}

header('Content-Type: application/json');
echo json_encode([
    'success'     => true,
    'chemin'      => $rel_path,
    'nom_fichier' => $file['name'],
    'taille_ko'   => $taille_ko,
    'type_doc'    => $type_doc,
]);
exit;
?>