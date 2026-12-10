<?php

/**
 * For the Cypress specs: the state of the development site, as JSON.
 *
 *   php tests/cypress/tools/state.php article <id>     an article with its stage, tags, field values, versions
 *   php tests/cypress/tools/state.php revision <id>    the revision of which <id> is the original (or null)
 *   php tests/cypress/tools/state.php plugin           the plugin's extension id and params
 *   php tests/cypress/tools/state.php file <path>      does images/... exist below the site root
 *   php tests/cypress/tools/state.php touch <id>       change an article as an editor would (for conflicts)
 *   php tests/cypress/tools/state.php checkin <id>     check an article in (a user left its edit form open)
 *   php tests/cypress/tools/state.php params <json>    merge JSON into the plugin's params
 *   php tests/cypress/tools/state.php language <id>,<code>   set an article's language
 *   php tests/cypress/tools/state.php publishup <id>,<days>  set an article's Start Publishing, days from now
 *   php tests/cypress/tools/state.php translations <code>    a stand-in Translator Feedback with this source language ('' removes it)
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$site   = __DIR__ . '/../../../joomla';
$config = $site . '/configuration.php';

if (!is_file($config)) {
    fwrite(STDERR, "No Joomla site at {$site}.\n");
    exit(1);
}

\define('_JEXEC', 1);
require $config;

$c  = new JConfig();
$db = new mysqli($c->host, $c->user, $c->password, $c->db);
$p  = $c->dbprefix;

$what = $argv[1] ?? '';
$arg  = $argv[2] ?? '';

/**
 * @return  list<array<string, mixed>>
 */
$rows = static function (string $sql, string $types = '', mixed ...$values) use ($db): array {
    $statement = $db->prepare($sql);

    if ($types !== '') {
        $statement->bind_param($types, ...$values);
    }

    $statement->execute();
    $result = $statement->get_result();

    return $result === false ? [] : array_values($result->fetch_all(MYSQLI_ASSOC));
};

switch ($what) {
    case 'article':
        $id      = (int) $arg;
        $article = $rows(
            "SELECT c.id, c.title, c.alias, c.catid, c.state, c.featured, c.created_by, c.modified, c.introtext, c.fulltext,
                    c.images, c.language, c.asset_id, a.stage_id
               FROM {$p}content c
               LEFT JOIN {$p}workflow_associations a ON a.item_id = c.id AND a.extension = 'com_content.article'
              WHERE c.id = ?",
            'i',
            $id
        )[0] ?? null;

        if ($article !== null) {
            $itemId              = 'com_content.article.' . $id;
            $article['tags']     = array_column($rows("SELECT tag_id FROM {$p}contentitem_tag_map WHERE type_alias = 'com_content.article' AND content_item_id = ?", 'i', $id), 'tag_id');
            $article['fields']   = array_column($rows("SELECT value FROM {$p}fields_values WHERE item_id = ?", 's', (string) $id), 'value');
            $article['versions'] = $rows("SELECT version_id, version_note, is_current, version_data FROM {$p}history WHERE item_id = ? ORDER BY version_id", 's', $itemId);
            $article['frontpage'] = \count($rows("SELECT content_id FROM {$p}content_frontpage WHERE content_id = ?", 'i', $id));
            $article['asset']    = $rows("SELECT id, parent_id, rules FROM {$p}assets WHERE name = ?", 's', 'com_content.article.' . $id)[0] ?? null;
        }

        echo json_encode($article) . "\n";
        break;

    case 'revision':
        echo json_encode($rows("SELECT * FROM {$p}workflow_revisions WHERE original_id = ?", 'i', (int) $arg)[0] ?? null) . "\n";
        break;

    case 'plugin':
        echo json_encode($rows("SELECT extension_id, enabled, params FROM {$p}extensions WHERE type = 'plugin' AND folder = 'workflow' AND element = 'revision'")[0]) . "\n";
        break;

    case 'file':
        $path = str_replace('..', '', $arg);
        echo json_encode(['exists' => file_exists($site . '/' . $path)]) . "\n";
        break;

    case 'touch':
        $id = (int) $arg;
        $rows("UPDATE {$p}content SET `fulltext` = CONCAT(`fulltext`, '<p>Changed by an editor.</p>'), modified = DATE_ADD(modified, INTERVAL 1 MINUTE) WHERE id = ?", 'i', $id);
        echo json_encode(['touched' => $id]) . "\n";
        break;

    case 'checkin':
        $id = (int) $arg;
        $rows("UPDATE {$p}content SET checked_out = NULL, checked_out_time = NULL WHERE id = ?", 'i', $id);
        echo json_encode(['checkedin' => $id]) . "\n";
        break;

    case 'access':
        // "<article id>,<view level>"
        [$id, $level] = array_map('intval', explode(',', $arg) + [1 => 1]);
        $rows("UPDATE {$p}content SET access = ? WHERE id = ?", 'ii', $level, $id);
        echo json_encode(['id' => $id, 'access' => $level]) . "\n";
        break;

    case 'publishup':
        // "<article id>,<days from now>": Start Publishing that many days away (negative: in the past)
        [$id, $days] = array_map('intval', explode(',', $arg) + [1 => 0]);
        $date        = gmdate('Y-m-d H:i:s', time() + $days * 86400);
        $rows("UPDATE {$p}content SET publish_up = ? WHERE id = ?", 'si', $date, $id);
        echo json_encode(['id' => $id, 'publish_up' => $date]) . "\n";
        break;

    case 'editown':
        // "<category id>,<1 allowed | 0 denied>" for the Author group (3)
        [$id, $allowed] = array_map('intval', explode(',', $arg) + [1 => 0]);
        $rules          = json_encode(['core.edit.own' => ['3' => $allowed]]);
        $rows("UPDATE {$p}assets SET rules = ? WHERE name = ?", 'ss', $rules, 'com_content.category.' . $id);
        echo json_encode(['category' => $id, 'rules' => $rules]) . "\n";
        break;

    case 'language':
        // "<article id>,<language code>"
        [$id, $language] = explode(',', $arg) + [1 => '*'];
        $id              = (int) $id;
        $rows("UPDATE {$p}content SET language = ? WHERE id = ?", 'si', $language, $id);
        echo json_encode(['id' => $id, 'language' => $language]) . "\n";
        break;

    case 'translations':
        // A stand-in for Translator Feedback (com_translations) with this source language; empty removes it.
        // A real com_translations is left alone.
        $real = $rows("SELECT extension_id FROM {$p}extensions WHERE type = 'component' AND element = 'com_translations' AND name <> 'com_translations [test]'");

        if ($real !== []) {
            fwrite(STDERR, "Translator Feedback is installed on this site
");
            exit(1);
        }

        $rows("DELETE FROM {$p}extensions WHERE type = 'component' AND element = 'com_translations' AND name = 'com_translations [test]'");

        if ($arg !== '') {
            $params = json_encode(['source_language' => $arg]);
            $rows(
                "INSERT INTO {$p}extensions (package_id, name, type, element, folder, client_id, enabled, access, protected, locked, manifest_cache, params, custom_data, ordering, state)
                 VALUES (0, 'com_translations [test]', 'component', 'com_translations', '', 1, 1, 1, 0, 0, '{}', ?, '', 0, 0)",
                's',
                $params
            );
        }

        echo json_encode(['translations' => $arg]) . "\n";
        break;

    case 'params':
        $current = json_decode((string) ($rows("SELECT params FROM {$p}extensions WHERE type = 'plugin' AND folder = 'workflow' AND element = 'revision'")[0]['params'] ?? '{}'), true);
        $params  = json_encode(array_merge(\is_array($current) ? $current : [], (array) json_decode($arg, true)));
        $rows("UPDATE {$p}extensions SET params = ? WHERE type = 'plugin' AND folder = 'workflow' AND element = 'revision'", 's', $params);
        echo $params . "\n";
        break;

    case 'transitioncategory':
        // "<transition id>,<category id>": Workflow - Category's category_id in the
        // transition's options (0 takes it out). Says whether that plugin is enabled.
        [$transitionId, $categoryId] = array_map('intval', explode(',', $arg . ',0'));
        $options = json_decode((string) ($rows("SELECT options FROM {$p}workflow_transitions WHERE id = ?", 'i', $transitionId)[0]['options'] ?? '{}'), true);
        $options = \is_array($options) ? $options : [];

        if ($categoryId > 0) {
            $options['category_id'] = $categoryId;
        } else {
            unset($options['category_id']);
        }

        $rows("UPDATE {$p}workflow_transitions SET options = ? WHERE id = ?", 'si', json_encode($options), $transitionId);
        $enabled = (int) ($rows("SELECT enabled FROM {$p}extensions WHERE type = 'plugin' AND folder = 'workflow' AND element = 'category'")[0]['enabled'] ?? 0);
        echo json_encode(['categoryPlugin' => $enabled === 1, 'options' => $options]) . "\n";
        break;

    default:
        fwrite(STDERR, "Unknown: {$what}\n");
        exit(1);
}
