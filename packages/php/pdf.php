<?php
/**
 * PDF generation for Quotes, Invoices, Contracts, Accounts, Contacts,
 * and Leads. The file is stored as a Document linked to the source
 * record. Line-item helpers follow AOS_PDF_Templates so quote tables fill.
 * dryRun returns the planned filename and does not write a PDF.
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * Modules that crm_generate_pdf will render.
 */
function suitecrm_mcp_pdf_modules(): array
{
    return ['AOS_Quotes', 'AOS_Invoices', 'AOS_Contracts', 'Accounts', 'Contacts', 'Leads'];
}

/**
 * Validate module, record, and template, then render and store a Document. dryRun skips the file write.
 */
function suitecrm_mcp_generate_pdf(array $input): array
{
    suitecrm_mcp_require_user();
    $module = (string) ($input['module'] ?? '');
    $id = (string) ($input['id'] ?? '');
    $templateId = (string) ($input['template_id'] ?? '');
    $dryRun = !empty($input['dryRun']);

    if (!in_array($module, suitecrm_mcp_pdf_modules(), true)) {
        throw new InvalidArgumentException('PDF module is not supported');
    }
    if (!ACLController::checkAccess($module, 'view', true) || !ACLController::checkAccess('Documents', 'edit', true)) {
        throw new RuntimeException('ACL denied for PDF generation', 403);
    }

    $bean = BeanFactory::getBean($module, $id);
    if (empty($bean) || empty($bean->id) || !$bean->ACLAccess('view')) {
        throw new RuntimeException('Record not found', 404);
    }
    $template = BeanFactory::getBean('AOS_PDF_Templates', $templateId);
    if (empty($template) || empty($template->id) || !$template->ACLAccess('view')) {
        throw new RuntimeException('PDF template not found', 404);
    }
    if (!empty($template->type) && $template->type !== $module) {
        throw new InvalidArgumentException('PDF template type does not match module');
    }

    $fileName = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) ($bean->name ?: $module)) . '.pdf';
    $preview = [
        'module' => $module,
        'id' => $bean->id,
        'template_id' => $template->id,
        'template' => $template->name,
        'filename' => $fileName,
    ];
    if ($dryRun) {
        return ['dryRun' => true, 'would_create' => $preview];
    }

    $pdfPath = suitecrm_mcp_render_pdf($bean, $template, $fileName);
    $document = suitecrm_mcp_store_pdf_document($bean, $fileName, $pdfPath);
    @unlink($pdfPath);

    return [
        'dryRun' => false,
        'created' => $preview + [
            'document_id' => $document->id,
            'document_revision_id' => $document->document_revision_id,
        ],
    ];
}

/**
 * Merge the PDF template with the record and line items, then write a temp PDF under upload/.
 */
function suitecrm_mcp_render_pdf(SugarBean $bean, SugarBean $template, string $fileName): string
{
    require_once 'modules/AOS_PDF_Templates/templateParser.php';
    require_once 'lib/PDF/PDFWrapper.php';

    $object = [
        $bean->module_dir => $bean->id,
        'Accounts' => $bean->billing_account_id ?? ($bean->account_id ?? ''),
        'Contacts' => $bean->billing_contact_id ?? ($bean->contact_id ?? ''),
        'Users' => $bean->assigned_user_id ?? '',
        'Currencies' => $bean->currency_id ?? '',
    ];

    [$lineItemsGroups, $lineItems] = suitecrm_mcp_pdf_line_items($bean);
    $variableName = strtolower((string) $bean->module_dir);
    $text = suitecrm_mcp_pdf_clean((string) $template->description);
    $header = suitecrm_mcp_pdf_clean((string) $template->pdfheader);
    $footer = suitecrm_mcp_pdf_clean((string) $template->pdffooter);
    $text = str_replace('<p><pagebreak /></p>', '<pagebreak />', $text);
    $text = preg_replace_callback('/\{DATE\s+(.*?)\}/', static fn ($m) => date($m[1]), $text) ?? $text;
    // AOS templates often hard-code $aos_quotes. Rewrite those tokens to the current module.
    foreach (['$aos_quotes', '$aos_invoices'] as $token) {
        $text = str_replace($token, '$' . $variableName, $text);
    }
    foreach (['total_amt', 'discount_amount', 'subtotal_amount', 'tax_amount', 'shipping_amount', 'total_amount'] as $field) {
        $text = str_replace('$' . $field, '$' . $variableName . '_' . $field, $text);
    }
    $text = suitecrm_mcp_populate_group_lines($text, $lineItemsGroups, $lineItems);
    $converted = templateParser::parse_template($text, $object);
    $header = templateParser::parse_template($header, $object);
    $footer = templateParser::parse_template($footer, $object);
    $printable = str_replace("\n", '<br />', (string) $converted);

    $relative = 'upload/mcp_' . create_guid() . '.pdf';
    $absolute = rtrim((string) ($GLOBALS['sugar_config']['upload_dir'] ?? 'upload/'), '/\\') . '/' . basename($relative);
    try {
        $pdf = \SuiteCRM\PDF\PDFWrapper::getPDFEngine();
        $pdf->configurePDF([
            'mode' => 'en',
            'page_size' => $template->page_size ?: 'A4',
            'font' => 'DejaVuSansCondensed',
            'margin_left' => $template->margin_left,
            'margin_right' => $template->margin_right,
            'margin_top' => $template->margin_top,
            'margin_bottom' => $template->margin_bottom,
            'margin_header' => $template->margin_header,
            'margin_footer' => $template->margin_footer,
            'orientation' => $template->orientation ?: 'Portrait',
        ]);
        $pdf->writeHeader($header);
        $pdf->writeFooter($footer);
        $pdf->writeHTML($printable);
        $pdf->outputPDF($relative, 'F');
    } catch (Throwable $e) {
        throw new RuntimeException('PDF generation failed: ' . $e->getMessage(), 500);
    }
    if (!is_file($absolute)) {
        throw new RuntimeException('PDF file was not written', 500);
    }
    return $absolute;
}

/**
 * Create a Document plus revision, copy the PDF into upload://, and relate it to the source bean.
 */
function suitecrm_mcp_store_pdf_document(SugarBean $bean, string $fileName, string $pdfPath): Document
{
    $doc = BeanFactory::newBean('Documents');
    $doc->document_name = $fileName;
    $doc->filename = $fileName;
    $doc->file_ext = 'pdf';
    $doc->file_mime_type = 'application/pdf';
    $doc->status_id = 'Active';
    $doc->revision = '1';
    $doc->doc_type = 'Sugar';
    $doc->assigned_user_id = $GLOBALS['current_user']->id ?? '';
    $doc->id = create_guid();
    $doc->new_with_id = true;

    $revision = BeanFactory::newBean('DocumentRevisions');
    $revision->id = create_guid();
    $revision->new_with_id = true;
    $revision->document_id = $doc->id;
    $revision->filename = $fileName;
    $revision->file_ext = 'pdf';
    $revision->file_mime_type = 'application/pdf';
    $revision->revision = '1';
    $revision->doc_type = 'Sugar';
    $revision->change_log = 'Created by SuiteCRM MCP';
    if (!copy($pdfPath, 'upload://' . $revision->id)) {
        throw new RuntimeException('Could not store PDF document', 500);
    }
    $revision->save();
    $doc->document_revision_id = $revision->id;
    $doc->save();
    $doc->retrieve($doc->id);
    if ($doc->document_revision_id !== $revision->id) {
        $doc->document_revision_id = $revision->id;
        $doc->save();
    }

    if ($bean->load_relationship('documents')) {
        $bean->documents->add($doc->id);
    }
    return $doc;
}

/**
 * Load AOS product/service lines grouped by group_id. Other modules return empty lists.
 */
function suitecrm_mcp_pdf_line_items(SugarBean $bean): array
{
    $groups = [];
    $items = [];
    if (!in_array($bean->module_dir, ['AOS_Quotes', 'AOS_Invoices', 'AOS_Contracts'], true)) {
        return [$groups, $items];
    }
    $lineBean = BeanFactory::newBean('AOS_Products_Quotes');
    $where = 'aos_products_quotes.parent_type = ' . $bean->db->quoted($bean->module_dir)
        . ' AND aos_products_quotes.parent_id = ' . $bean->db->quoted($bean->id);
    foreach ($lineBean->get_full_list('number', $where) ?: [] as $line) {
        $groups[$line->group_id][$line->id] = $line->product_id;
        $items[$line->id] = $line->product_id;
    }
    return [$groups, $items];
}

/**
 * Strip script tags and decode entities before the PDF engine sees the HTML.
 */
function suitecrm_mcp_pdf_clean(string $html): string
{
    $search = ['/<script[^>]*?>.*?<\/script>/si', '/([\r\n])[\s]+/'];
    $html = preg_replace($search, ['', '\1'], $html) ?? $html;
    return html_entity_decode($html, ENT_QUOTES, 'UTF-8');
}

/**
 * Repeat the template group block once per line-item group. Falls back to product/service lines when no groups are used.
 */
function suitecrm_mcp_populate_group_lines($text, $lineItemsGroups, $lineItems, $element = 'table')
{
    $firstValue = '';
    $firstNum = 0;
    $lastValue = '';
    $lastNum = 0;
    $startElement = '<' . $element;
    $endElement = '</' . $element . '>';
    $groups = BeanFactory::newBean('AOS_Line_Item_Groups');
    foreach ($groups->field_defs as $name => $arr) {
        if (!((isset($arr['dbType']) && strtolower($arr['dbType']) == 'id') || $arr['type'] == 'id' || $arr['type'] == 'link')) {
            $curNum = strpos((string) $text, '$aos_line_item_groups_' . $name);
            if ($curNum) {
                if ($curNum < $firstNum || $firstNum == 0) {
                    $firstValue = '$aos_line_item_groups_' . $name;
                    $firstNum = $curNum;
                }
                if ($curNum > $lastNum) {
                    $lastValue = '$aos_line_item_groups_' . $name;
                    $lastNum = $curNum;
                }
            }
        }
    }
    if ($firstValue !== '' && $lastValue !== '') {
        $parts = explode($firstValue, $text);
        $text = $parts[0];
        $parts = explode($lastValue, $parts[1]);
        $groupPart = $lastValue === $firstValue ? $firstValue . $parts[0] : $firstValue . $parts[0] . $lastValue;
        if ((is_countable($lineItemsGroups) ? count($lineItemsGroups) : 0) != 0) {
            $tcount = strrpos($text, $startElement);
            $lsValue = substr($text, $tcount);
            $tcount = strpos($lsValue, '>') + 1;
            $lsValue = substr($lsValue, 0, $tcount);
            $tcount = strpos($parts[1], $endElement) + strlen($endElement);
            $leValue = substr($parts[1], 0, $tcount);
            $tdTemp = explode($lsValue, $text);
            $groupPart = $lsValue . $tdTemp[(is_countable($tdTemp) ? count($tdTemp) : 0) - 1] . $groupPart . $leValue;
            $text = $tdTemp[0];
            foreach ($lineItemsGroups as $group_id => $lineItemsArray) {
                $groupPartTemp = suitecrm_mcp_populate_product_lines($groupPart, $lineItemsArray);
                $groupPartTemp = suitecrm_mcp_populate_service_lines($groupPartTemp, $lineItemsArray);
                $obb = ['AOS_Line_Item_Groups' => $group_id];
                $text .= templateParser::parse_template($groupPartTemp, $obb);
                $text .= '<br />';
            }
            $tcount = strpos($parts[1], $endElement) + strlen($endElement);
            $parts[1] = substr($parts[1], $tcount);
        } else {
            $tcount = strrpos($text, $startElement);
            $text = substr($text, 0, $tcount);
            $tcount = strpos($parts[1], $endElement) + strlen($endElement);
            $parts[1] = substr($parts[1], $tcount);
        }
        $text .= $parts[1];
    } else {
        $text = suitecrm_mcp_populate_product_lines($text, $lineItems);
        $text = suitecrm_mcp_populate_service_lines($text, $lineItems);
    }
    return $text;
}

/**
 * Repeat the product row template for each product line (product_id set).
 */
function suitecrm_mcp_populate_product_lines($text, $lineItems, $element = 'tr')
{
    $firstValue = '';
    $firstNum = 0;
    $lastValue = '';
    $lastNum = 0;
    $startElement = '<' . $element;
    $endElement = '</' . $element . '>';
    $product_quote = BeanFactory::newBean('AOS_Products_Quotes');
    foreach ($product_quote->field_defs as $name => $arr) {
        if (!((isset($arr['dbType']) && strtolower($arr['dbType']) == 'id') || $arr['type'] == 'id' || $arr['type'] == 'link')) {
            $curNum = strpos((string) $text, '$aos_products_quotes_' . $name);
            if ($curNum) {
                if ($curNum < $firstNum || $firstNum == 0) {
                    $firstValue = '$aos_products_quotes_' . $name;
                    $firstNum = $curNum;
                }
                if ($curNum > $lastNum) {
                    $lastValue = '$aos_products_quotes_' . $name;
                    $lastNum = $curNum;
                }
            }
        }
    }
    $product = BeanFactory::newBean('AOS_Products');
    foreach ($product->field_defs as $name => $arr) {
        if (!((isset($arr['dbType']) && strtolower($arr['dbType']) == 'id') || $arr['type'] == 'id' || $arr['type'] == 'link')) {
            $curNum = strpos((string) $text, '$aos_products_' . $name);
            if ($curNum) {
                if ($curNum < $firstNum || $firstNum == 0) {
                    $firstValue = '$aos_products_' . $name;
                    $firstNum = $curNum;
                }
                if ($curNum > $lastNum) {
                    $lastValue = '$aos_products_' . $name;
                    $lastNum = $curNum;
                }
            }
        }
    }
    if ($firstValue !== '' && $lastValue !== '') {
        $tparts = explode($firstValue, $text);
        $temp = $tparts[0];
        if ($firstNum === $lastNum) {
            $linePart = $firstValue;
        } else {
            $tparts = explode($lastValue, $tparts[1]);
            $linePart = $firstValue . $tparts[0] . $lastValue;
        }
        $tcount = strrpos($temp, $startElement);
        $lsValue = substr($temp, $tcount);
        $tcount = strpos($lsValue, '>') + 1;
        $lsValue = substr($lsValue, 0, $tcount);
        $tcount = strpos($tparts[1], $endElement) + strlen($endElement);
        $leValue = substr($tparts[1], 0, $tcount);
        $tdTemp = explode($lsValue, $temp);
        $linePart = $lsValue . $tdTemp[(is_countable($tdTemp) ? count($tdTemp) : 0) - 1] . $linePart . $leValue;
        $parts = explode($linePart, $text);
        $text = $parts[0];
        if ((is_countable($lineItems) ? count($lineItems) : 0) != 0) {
            foreach ($lineItems as $id => $productId) {
                if ($productId != null && $productId != '0') {
                    $obb = ['AOS_Products_Quotes' => $id, 'AOS_Products' => $productId];
                    $text .= templateParser::parse_template($linePart, $obb);
                }
            }
        }
        $partsCount = is_countable($parts) ? count($parts) : 0;
        for ($i = 1; $i < $partsCount; $i++) {
            $text .= $parts[$i];
        }
    }
    return $text;
}

/**
 * Repeat the service row template for each service line (product_id empty).
 */
function suitecrm_mcp_populate_service_lines($text, $lineItems, $element = 'tr')
{
    $firstValue = '';
    $firstNum = 0;
    $lastValue = '';
    $lastNum = 0;
    $startElement = '<' . $element;
    $endElement = '</' . $element . '>';
    $text = str_replace('$aos_services_quotes_service', '$aos_services_quotes_product', (string) $text);
    $product_quote = BeanFactory::newBean('AOS_Products_Quotes');
    foreach ($product_quote->field_defs as $name => $arr) {
        if (!((isset($arr['dbType']) && strtolower($arr['dbType']) == 'id') || $arr['type'] == 'id' || $arr['type'] == 'link')) {
            $curNum = strpos($text, '$aos_services_quotes_' . $name);
            if ($curNum) {
                if ($curNum < $firstNum || $firstNum == 0) {
                    $firstValue = '$aos_products_quotes_' . $name;
                    $firstNum = $curNum;
                }
                if ($curNum > $lastNum) {
                    $lastValue = '$aos_products_quotes_' . $name;
                    $lastNum = $curNum;
                }
            }
        }
    }
    if ($firstValue !== '' && $lastValue !== '') {
        $text = str_replace('$aos_products', '$aos_null', $text);
        $text = str_replace('$aos_services', '$aos_products', $text);
        $tparts = explode($firstValue, $text);
        $temp = $tparts[0];
        if ($firstNum === $lastNum) {
            $linePart = $firstValue;
        } else {
            $tparts = explode($lastValue, $tparts[1]);
            $linePart = $firstValue . $tparts[0] . $lastValue;
        }
        $tcount = strrpos($temp, $startElement);
        $lsValue = substr($temp, $tcount);
        $tcount = strpos($lsValue, '>') + 1;
        $lsValue = substr($lsValue, 0, $tcount);
        $tcount = strpos($tparts[1], $endElement) + strlen($endElement);
        $leValue = substr($tparts[1], 0, $tcount);
        $tdTemp = explode($lsValue, $temp);
        $linePart = $lsValue . $tdTemp[(is_countable($tdTemp) ? count($tdTemp) : 0) - 1] . $linePart . $leValue;
        $parts = explode($linePart, $text);
        $text = $parts[0];
        if ((is_countable($lineItems) ? count($lineItems) : 0) != 0) {
            foreach ($lineItems as $id => $productId) {
                if ($productId == null || $productId == '0') {
                    $obb = ['AOS_Products_Quotes' => $id];
                    $text .= templateParser::parse_template($linePart, $obb);
                }
            }
        }
        $partsCount = is_countable($parts) ? count($parts) : 0;
        for ($i = 1; $i < $partsCount; $i++) {
            $text .= $parts[$i];
        }
    }
    return $text;
}
