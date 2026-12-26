<?php
/**
 * Email preview and send. Preview merges a template with an optional
 * parent record and does not send. Send needs Emails edit ACL. Passwords
 * never appear in the response. dryRun plans the send and stops.
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * Resolve subject and body, including template merge, and return them without sending.
 */
function suitecrm_mcp_preview_template(array $input): array
{
    suitecrm_mcp_require_user();
    $parsed = suitecrm_mcp_resolve_email_content($input);
    return [
        'template_id' => $parsed['template_id'],
        'subject' => $parsed['subject'],
        'body' => $parsed['body'],
        'parent_type' => $parsed['parent_type'],
        'parent_id' => $parsed['parent_id'],
    ];
}

/**
 * Send through system SMTP or a named outbound account. dryRun returns recipients and subject only.
 */
function suitecrm_mcp_send_email(array $input): array
{
    suitecrm_mcp_require_user();
    if (!ACLController::checkAccess('Emails', 'edit', true)) {
        throw new RuntimeException('ACL denied for email', 403);
    }

    $parsed = suitecrm_mcp_resolve_email_content($input);
    $to = suitecrm_mcp_parse_addresses((string) ($input['to'] ?? ''));
    $cc = suitecrm_mcp_parse_addresses((string) ($input['cc'] ?? ''), true);
    if ($to === []) {
        throw new InvalidArgumentException('to address required');
    }
    $outboundId = (string) ($input['outbound_account_id'] ?? '');
    $outbound = null;
    $path = 'system';
    if ($outboundId !== '') {
        $outbound = BeanFactory::getBean('OutboundEmailAccounts', $outboundId);
        if (empty($outbound) || empty($outbound->id) || !$outbound->ACLAccess('view')) {
            throw new RuntimeException('Outbound account not found', 404);
        }
        $path = ($outbound->type === 'system' || $outbound->type === 'system-override') ? 'system' : 'outbound';
    } else {
        require_once 'custom/suitecrm_mcp/admin.php';
        $outbound = suitecrm_mcp_system_outbound();
        if (empty($outbound) || empty($outbound->id)) {
            throw new RuntimeException('System outbound account is not configured', 502);
        }
    }

    $documentId = (string) ($input['document_id'] ?? '');
    $preview = [
        'to' => array_column($to, 'email'),
        'cc' => array_column($cc, 'email'),
        'subject' => $parsed['subject'],
        'smtp' => $path,
        'outbound_account_id' => $outbound->id ?? null,
        'parent_type' => $parsed['parent_type'],
        'parent_id' => $parsed['parent_id'],
        'document_id' => $documentId !== '' ? $documentId : null,
    ];
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_send' => $preview];
    }

    require_once 'modules/Emails/Email.php';
    $email = BeanFactory::newBean('Emails');
    $email->name = $parsed['subject'];
    $email->description_html = $parsed['body'];
    $email->description = trim(html_entity_decode(strip_tags($parsed['body']), ENT_QUOTES, 'UTF-8'));
    $email->to_addrs = implode(', ', array_column($to, 'email'));
    $email->to_addrs_names = $email->to_addrs;
    $email->to_addrs_arr = $to;
    $email->cc_addrs = implode(', ', array_column($cc, 'email'));
    $email->cc_addrs_names = $email->cc_addrs;
    $email->cc_addrs_arr = $cc;
    $email->type = 'draft';
    $email->status = 'draft';
    $email->parent_type = $parsed['parent_type'];
    $email->parent_id = $parsed['parent_id'];
    $email->assigned_user_id = $GLOBALS['current_user']->id;
    $email->from_addr = (string) ($outbound->smtp_from_addr ?? '');
    $email->from_name = (string) ($outbound->smtp_from_name ?? '');
    $email->save();

    if ($documentId !== '') {
        $email->saved_attachments = [suitecrm_mcp_attach_document($email, $documentId)];
    }

    // sendFromOutbound uses the chosen account's SMTP, not a password from the MCP payload.
    $sent = $email->sendFromOutbound($outbound);
    if (!$sent) {
        throw new RuntimeException('Email send failed. Check SMTP or the outbound account.', 502);
    }

    $email->type = 'out';
    $email->status = 'sent';
    $email->save();

    return ['dryRun' => false, 'sent' => $preview + ['email_id' => $email->id]];
}

/**
 * Generate a PDF Document, then send it as an attachment. dryRun previews both steps.
 */
function suitecrm_mcp_email_pdf(array $input): array
{
    $dryRun = !empty($input['dryRun']);
    $pdfInput = [
        'module' => $input['module'] ?? '',
        'id' => $input['id'] ?? '',
        'template_id' => $input['template_id'] ?? '',
        'dryRun' => $dryRun,
    ];
    $pdf = suitecrm_mcp_generate_pdf($pdfInput);
    $mailInput = $input;
    $mailInput['parent_type'] = $input['module'] ?? ($input['parent_type'] ?? '');
    $mailInput['parent_id'] = $input['id'] ?? ($input['parent_id'] ?? '');
    if (empty($mailInput['subject']) && empty($mailInput['email_template_id'])) {
        $mailInput['subject'] = 'CRM PDF';
    }
    if (empty($mailInput['body']) && empty($mailInput['email_template_id'])) {
        $mailInput['body'] = 'Please find the attached PDF.';
    }
    if ($dryRun) {
        $mail = suitecrm_mcp_send_email($mailInput + ['dryRun' => true]);
        return ['dryRun' => true, 'would_create' => $pdf['would_create'], 'would_send' => $mail['would_send']];
    }
    $mailInput['document_id'] = $pdf['created']['document_id'];
    $mail = suitecrm_mcp_send_email($mailInput);
    return ['dryRun' => false, 'created' => $pdf['created'], 'sent' => $mail['sent']];
}

/**
 * Fill subject/body from a template and optional parent record. Merge runs only when a parent is present.
 */
function suitecrm_mcp_resolve_email_content(array $input): array
{
    $parentType = (string) ($input['parent_type'] ?? $input['module'] ?? '');
    $parentId = (string) ($input['parent_id'] ?? '');
    $templateId = (string) ($input['email_template_id'] ?? '');
    $subject = (string) ($input['subject'] ?? '');
    $body = (string) ($input['body'] ?? '');

    $beanArr = [];
    if ($parentType !== '' && $parentId !== '') {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $parentType)) {
            throw new InvalidArgumentException('Invalid parent module');
        }
        $parent = BeanFactory::getBean($parentType, $parentId);
        if (empty($parent) || empty($parent->id) || !$parent->ACLAccess('view')) {
            throw new RuntimeException('Parent record not found', 404);
        }
        $beanArr[$parentType] = $parent->id;
        if (!empty($parent->account_id)) {
            $beanArr['Accounts'] = $parent->account_id;
        }
        if ($parentType === 'Contacts') {
            $beanArr['Contacts'] = $parent->id;
        }
    }

    if ($templateId !== '') {
        $template = BeanFactory::getBean('EmailTemplates', $templateId);
        if (empty($template) || empty($template->id) || !$template->ACLAccess('view')) {
            throw new RuntimeException('Email template not found', 404);
        }
        $subject = $subject !== '' ? $subject : (string) $template->subject;
        $body = $body !== '' ? $body : (string) ($template->body_html ?: $template->body);
        if ($beanArr !== []) {
            $subject = $template->parse_template($subject, $beanArr);
            $body = $template->parse_template($body, $beanArr);
        }
    }
    if ($subject === '' || $body === '') {
        throw new InvalidArgumentException('subject and body, or email_template_id, required');
    }

    return [
        'template_id' => $templateId !== '' ? $templateId : null,
        'subject' => $subject,
        'body' => $body,
        'parent_type' => $parentType !== '' ? $parentType : null,
        'parent_id' => $parentId !== '' ? $parentId : null,
    ];
}

/**
 * Split a comma or semicolon address list. Accepts Name <email> and rejects invalid addresses.
 */
function suitecrm_mcp_parse_addresses(string $raw, bool $allowEmpty = false): array
{
    $raw = trim($raw);
    if ($raw === '') {
        if ($allowEmpty) {
            return [];
        }
        throw new InvalidArgumentException('email address required');
    }
    $out = [];
    foreach (preg_split('/[,;]/', $raw) ?: [] as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        $email = $part;
        $display = '';
        if (preg_match('/^(.*)<([^>]+)>$/', $part, $match)) {
            $display = trim($match[1], " \t\"");
            $email = trim($match[2]);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid email address');
        }
        $out[] = ['email' => $email, 'display' => $display];
    }
    if ($out === [] && !$allowEmpty) {
        throw new InvalidArgumentException('email address required');
    }
    return $out;
}

/**
 * Copy a Document revision onto a Note linked to the outbound Email.
 */
function suitecrm_mcp_attach_document(Email $email, string $documentId): Note
{
    $doc = BeanFactory::getBean('Documents', $documentId);
    if (empty($doc) || empty($doc->id) || !$doc->ACLAccess('view')) {
        throw new RuntimeException('Document not found', 404);
    }
    $revision = BeanFactory::getBean('DocumentRevisions', $doc->document_revision_id);
    if (empty($revision) || empty($revision->id)) {
        throw new RuntimeException('Document file not found', 404);
    }
    $note = BeanFactory::newBean('Notes');
    $note->name = $revision->filename ?: $doc->document_name;
    $note->filename = $revision->filename ?: $doc->filename;
    $note->file_mime_type = $revision->file_mime_type ?: 'application/pdf';
    $note->parent_id = $email->id;
    $note->parent_type = 'Emails';
    $note->save();
    $upload = rtrim((string) ($GLOBALS['sugar_config']['upload_dir'] ?? 'upload/'), '/\\') . '/';
    $src = is_file('upload://' . $revision->id) ? 'upload://' . $revision->id : $upload . $revision->id;
    $dst = $upload . $note->id;
    if (!is_file($src) || !copy($src, $dst)) {
        throw new RuntimeException('Could not attach PDF', 500);
    }
    return $note;
}
