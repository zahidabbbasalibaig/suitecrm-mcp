<?php
/**
 * Note attachment get/set. Bytes travel as base64. Size cap is 2MB.
 * Uploads also reject SuiteCRM upload_badext extensions. dryRun does
 * not write the file.
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * Maximum note attachment size in bytes (2MB).
 */
function suitecrm_mcp_note_file_limit(): int
{
    return 2 * 1024 * 1024;
}

/**
 * Return a Notes file as base64 after view ACL and the 2MB cap.
 */
function suitecrm_mcp_get_note_attachment(array $input): array
{
    suitecrm_mcp_require_user();
    $note = BeanFactory::getBean('Notes', (string) ($input['id'] ?? ''));
    if (empty($note) || empty($note->id) || !$note->ACLAccess('view')) {
        throw new RuntimeException('Note not found', 404);
    }
    if (empty($note->filename)) {
        throw new RuntimeException('Note has no attachment', 404);
    }
    $path = "upload://{$note->id}";
    if (!is_file($path)) {
        throw new RuntimeException('Attachment file missing', 404);
    }
    $size = filesize($path);
    if ($size === false || $size > suitecrm_mcp_note_file_limit()) {
        throw new InvalidArgumentException('Attachment is larger than 2MB');
    }
    $bytes = file_get_contents($path);
    if ($bytes === false) {
        throw new RuntimeException('Could not read attachment', 500);
    }
    return [
        'id' => $note->id,
        'filename' => $note->filename,
        'file_mime_type' => $note->file_mime_type,
        'size' => strlen($bytes),
        'file' => base64_encode($bytes),
    ];
}

/**
 * Write a base64 file onto an existing Note. basename() plus badext block path tricks and blocked types.
 */
function suitecrm_mcp_set_note_attachment(array $input): array
{
    suitecrm_mcp_require_user();
    $id = (string) ($input['id'] ?? '');
    // basename strips directory parts so a filename cannot escape upload/.
    $filename = basename((string) ($input['filename'] ?? ''));
    $dryRun = !empty($input['dryRun']);
    if ($id === '' || $filename === '' || $filename === '.' || $filename === '..') {
        throw new InvalidArgumentException('id and filename required');
    }
    $note = BeanFactory::getBean('Notes', $id);
    if (empty($note) || empty($note->id) || !$note->ACLAccess('edit')) {
        throw new RuntimeException('Note not found or not editable', 404);
    }
    $raw = (string) ($input['file'] ?? '');
    $bytes = base64_decode($raw, true);
    if ($bytes === false) {
        throw new InvalidArgumentException('file must be base64');
    }
    if (strlen($bytes) > suitecrm_mcp_note_file_limit()) {
        throw new InvalidArgumentException('Attachment is larger than 2MB');
    }
    global $sugar_config;
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if ($ext !== '' && in_array($ext, $sugar_config['upload_badext'] ?? [], true)) {
        throw new InvalidArgumentException('File type is not allowed');
    }
    if ($dryRun) {
        return ['dryRun' => true, 'would_attach' => ['id' => $note->id, 'filename' => $filename, 'size' => strlen($bytes)]];
    }
    require_once 'include/upload_file.php';
    $upload = new UploadFile('uploadfile');
    $upload->set_for_soap($filename, $bytes);
    $note->filename = $upload->get_stored_file_name();
    $note->file_mime_type = $upload->getMimeSoap($note->filename);
    $note->save();
    $upload->final_move($note->id);
    return ['id' => $note->id, 'filename' => $note->filename, 'file_mime_type' => $note->file_mime_type, 'size' => strlen($bytes)];
}
