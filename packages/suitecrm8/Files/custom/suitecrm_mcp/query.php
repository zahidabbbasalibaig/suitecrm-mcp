<?php
/**
 * Read-only JSON query. Rejects sql/where/query strings. Compiles nested
 * and/or filters with quoted values, then applies ACL and deleted=0.
 * Aggregations scan up to 2000 rows in PHP rather than emitting GROUP BY SQL.
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * Run a JSON query. Rejects SQL-shaped keys. Caps the result at 100 rows after an ACL-filtered scan.
 */
function suitecrm_mcp_query(array $input): array
{
    suitecrm_mcp_require_user();
    // Callers must send JSON filters. Raw SQL never reaches SuiteCRM.
    if (isset($input['sql']) || isset($input['where']) || isset($input['query'])) {
        throw new InvalidArgumentException('SQL strings are rejected. Send module, fields, and filter JSON.');
    }

    $module = (string) ($input['module'] ?? '');
    $bean = suitecrm_mcp_bean($module);
    $fields = $input['fields'] ?? ['name'];
    if (!is_array($fields) || $fields === []) {
        throw new InvalidArgumentException('fields must be a non-empty array');
    }
    foreach ($fields as $field) {
        if (!is_string($field) || !suitecrm_mcp_allowed_field($bean, $field)) {
            throw new InvalidArgumentException('Field is not allowed: ' . (string) $field);
        }
    }

    $limit = (int) ($input['limit'] ?? 20);
    if ($limit < 1) {
        $limit = 1;
    }
    if ($limit > 100) {
        $limit = 100;
    }

    // Soft-deleted rows stay out of every query.
    $where = $bean->table_name . '.deleted = 0';
    if (!empty($input['filter'])) {
        $where .= ' AND (' . suitecrm_mcp_compile_filter($bean, $input['filter'], 1) . ')';
    }

    $order = '';
    if (!empty($input['sort']) && is_string($input['sort'])) {
        $sort = $input['sort'];
        $dir = 'ASC';
        if (str_starts_with($sort, '-')) {
            $dir = 'DESC';
            $sort = substr($sort, 1);
        }
        if (!suitecrm_mcp_allowed_field($bean, $sort) || empty($bean->field_defs[$sort]['type']) || ($bean->field_defs[$sort]['source'] ?? '') === 'non-db') {
            throw new InvalidArgumentException('Sort field is not allowed');
        }
        $order = $bean->table_name . '.' . $sort . ' ' . $dir;
    }

    // ponytail: scan cap 2000 then aggregate in PHP; upgrade path is SQL GROUP BY with quoted identifiers
    $scanCap = 2000;
    $list = $bean->get_full_list($order, $where) ?: [];
    if (count($list) > $scanCap) {
        $list = array_slice($list, 0, $scanCap);
    }

    $relate = $input['relate'] ?? null;
    $groupBy = $input['groupBy'] ?? [];
    $aggregate = $input['aggregate'] ?? [];

    if (!empty($groupBy) || !empty($aggregate)) {
        return suitecrm_mcp_aggregate($bean, $list, $fields, $groupBy, $aggregate, $limit, $module, $input['filter'] ?? null);
    }

    $rows = [];
    foreach (array_slice($list, 0, $limit) as $record) {
        // get_full_list is not a per-row ACL filter. Skip records this user cannot view.
        if (!$record->ACLAccess('view')) {
            continue;
        }
        $row = suitecrm_mcp_row($record, $fields);
        if (is_array($relate) && !empty($relate['link'])) {
            $row['_related'] = suitecrm_mcp_related($record, $relate);
        }
        $rows[] = $row;
    }

    return [
        'module' => $module,
        'count' => count($rows),
        'rows' => $rows,
        'explanation' => sprintf('Read %d %s records with deleted=0 and ACL.', count($rows), $module),
    ];
}

/**
 * Turn a nested filter object into a quoted WHERE fragment. Max depth is 3. Identifiers come from the bean, values go through db->quoted.
 */
function suitecrm_mcp_compile_filter(SugarBean $bean, $filter, int $depth): string
{
    if ($depth > 3) {
        throw new InvalidArgumentException('Filter depth max is 3');
    }
    if (!is_array($filter)) {
        throw new InvalidArgumentException('Filter must be JSON');
    }
    if (isset($filter['and']) || isset($filter['or'])) {
        $join = isset($filter['and']) ? 'AND' : 'OR';
        $parts = $filter['and'] ?? $filter['or'];
        if (!is_array($parts) || $parts === []) {
            throw new InvalidArgumentException('and/or needs a list of filters');
        }
        $compiled = [];
        foreach ($parts as $part) {
            $compiled[] = '(' . suitecrm_mcp_compile_filter($bean, $part, $depth + 1) . ')';
        }
        return implode(' ' . $join . ' ', $compiled);
    }

    $field = (string) ($filter['field'] ?? '');
    $op = strtolower((string) ($filter['op'] ?? 'eq'));
    if (!suitecrm_mcp_allowed_field($bean, $field)) {
        throw new InvalidArgumentException('Filter field is not allowed: ' . $field);
    }
    if (($bean->field_defs[$field]['source'] ?? '') === 'non-db' && $field !== 'id') {
        throw new InvalidArgumentException('Filter field is not stored: ' . $field);
    }

    $column = $bean->table_name . '.' . $field;
    $db = $bean->db;
    $ops = [
        'eq' => '=',
        'neq' => '<>',
        'gt' => '>',
        'gte' => '>=',
        'lt' => '<',
        'lte' => '<=',
        'like' => 'LIKE',
    ];

    if ($op === 'is_null') {
        $isNull = !empty($filter['value']);
        return $isNull ? "$column IS NULL" : "$column IS NOT NULL";
    }
    if ($op === 'in') {
        $values = $filter['value'] ?? [];
        if (!is_array($values) || $values === [] || count($values) > 50) {
            throw new InvalidArgumentException('in needs 1 to 50 values');
        }
        $quoted = [];
        foreach ($values as $value) {
            $quoted[] = $db->quoted((string) $value);
        }
        return $column . ' IN (' . implode(',', $quoted) . ')';
    }
    if (!isset($ops[$op])) {
        throw new InvalidArgumentException('Unsupported operator');
    }
    if (!array_key_exists('value', $filter)) {
        throw new InvalidArgumentException('Filter value required');
    }
    return $column . ' ' . $ops[$op] . ' ' . $db->quoted((string) $filter['value']);
}

/**
 * Load up to 20 ACL-visible related beans on one link and return allowlisted fields.
 */
function suitecrm_mcp_related(SugarBean $bean, array $relate): array
{
    $link = (string) $relate['link'];
    if (!preg_match('/^[A-Za-z0-9_]+$/', $link) || !$bean->load_relationship($link)) {
        throw new InvalidArgumentException('Unknown relationship link');
    }
    $fields = $relate['fields'] ?? ['name'];
    $out = [];
    foreach ($bean->$link->getBeans() as $related) {
        if (!$related->ACLAccess('view')) {
            continue;
        }
        $safe = [];
        foreach ($fields as $field) {
            if (is_string($field) && suitecrm_mcp_allowed_field($related, $field)) {
                $safe[] = $field;
            }
        }
        $out[] = suitecrm_mcp_row($related, $safe ?: ['name']);
        if (count($out) >= 20) {
            break;
        }
    }
    return $out;
}

/**
 * Group scanned beans in PHP and run count/sum/avg/min/max. Used because the scan cap is already in memory.
 */
function suitecrm_mcp_aggregate(SugarBean $bean, array $list, array $fields, $groupBy, $aggregate, int $limit, string $module, $filter): array
{
    if (!is_array($groupBy)) {
        $groupBy = [];
    }
    if (!is_array($aggregate) || $aggregate === []) {
        $aggregate = [['fn' => 'count', 'as' => 'count']];
    }
    foreach ($groupBy as $field) {
        if (!is_string($field) || !suitecrm_mcp_allowed_field($bean, $field)) {
            throw new InvalidArgumentException('groupBy field is not allowed');
        }
    }
    $allowedFn = ['count', 'sum', 'avg', 'min', 'max'];
    $groups = [];
    foreach ($list as $record) {
        // Aggregates only the rows this user can view.
        if (!$record->ACLAccess('view')) {
            continue;
        }
        $keyParts = [];
        foreach ($groupBy as $field) {
            $keyParts[] = (string) ($record->$field ?? '');
        }
        $key = implode("\t", $keyParts);
        if (!isset($groups[$key])) {
            $groups[$key] = ['rows' => [], 'key' => $keyParts];
        }
        $groups[$key]['rows'][] = $record;
    }

    $rows = [];
    foreach ($groups as $group) {
        $row = [];
        foreach ($groupBy as $i => $field) {
            $row[$field] = $group['key'][$i];
        }
        foreach ($aggregate as $agg) {
            $fn = strtolower((string) ($agg['fn'] ?? 'count'));
            $as = (string) ($agg['as'] ?? $fn);
            $field = (string) ($agg['field'] ?? '');
            if (!in_array($fn, $allowedFn, true) || !preg_match('/^[A-Za-z0-9_]+$/', $as)) {
                throw new InvalidArgumentException('Invalid aggregation');
            }
            if ($fn !== 'count' && !suitecrm_mcp_allowed_field($bean, $field)) {
                throw new InvalidArgumentException('Aggregate field is not allowed');
            }
            $values = [];
            foreach ($group['rows'] as $record) {
                $values[] = $fn === 'count' ? 1 : (float) ($record->$field ?? 0);
            }
            $row[$as] = match ($fn) {
                'count' => count($group['rows']),
                'sum' => array_sum($values),
                'avg' => $values ? array_sum($values) / count($values) : 0,
                'min' => $values ? min($values) : 0,
                'max' => $values ? max($values) : 0,
            };
        }
        $rows[] = $row;
        if (count($rows) >= $limit) {
            break;
        }
    }

    return [
        'module' => $module,
        'count' => count($rows),
        'rows' => $rows,
        'explanation' => sprintf('Aggregated %s with deleted=0 and ACL. Filter applied: %s.', $module, $filter ? 'yes' : 'no'),
    ];
}
