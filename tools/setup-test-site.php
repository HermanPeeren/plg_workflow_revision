<?php

/**
 * Set up the development site for the Cypress specs and the manual tests.
 *
 *   php tools/setup-test-site.php            # ./joomla
 *   php tools/setup-test-site.php ../site
 *
 * Safe to run again: it creates what is missing, and starts the test articles afresh
 * (articles with "[test]" in the title, their drafts, revisions and copied media).
 *
 * - workflows switched on for articles;
 * - a workflow "Revision [test]": Draft → Published → Revision Draft → Revision Review,
 *   with the transitions Publish, Start revision (draft), Submit revision (review),
 *   Back to draft (draft), Approve revision (approved) and Discard revision (trash);
 *   Authors may run Start and Submit;
 * - categories "Revision [test]" (that workflow) with Manual, Revision Draft and Revision
 *   Review under it (Authors may not edit their own articles in Manual and Review), and
 *   "Other [test]" in the Basic Workflow, which has a revision transition too, but which
 *   the plugin excludes;
 * - users author and author2 (Author) and publisher (Publisher), with the password
 *   "testPassword" of the git-ignored cypress.env.json;
 * - System - Restricted FS jailing Authors; Workflow - Revision enabled with its
 *   categories, and Content - Revision enabled (the Revise button, no Edit link);
 * - a tag and a custom field, and test articles with images;
 * - no article layout override of 1.2 in Cassiopeia: Content - Revision replaced it.
 *
 * Prints the IDs as JSON for the specs. Only for a development site: it writes to the
 * database directly.
 */

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\CMS\Table\Asset;
use Joomla\CMS\Table\Category;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

$repository = \dirname(__DIR__);
$site       = realpath($argv[1] ?? $repository . '/joomla');

if ($site === false || !is_file($site . '/configuration.php')) {
    fwrite(STDERR, "No Joomla site there.\n");
    exit(1);
}

$env      = json_decode((string) @file_get_contents($repository . '/cypress.env.json'), true);
$password = \is_array($env) ? (string) ($env['testPassword'] ?? '') : '';

if ($password === '') {
    fwrite(STDERR, "cypress.env.json needs a testPassword for the test users.\n");
    exit(1);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $site);

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');

Factory::$application = $container->get(\Joomla\Console\Application::class);

/** @var DatabaseInterface $db */
$db  = $container->get(DatabaseInterface::class);
$now = Factory::getDate()->toSql();

/**
 * The ID of the row with this value in this column, or 0.
 *
 * @param  array<string, int>  $where
 */
$find = static function (string $table, string $value, array $where = [], string $column = 'title') use ($db): int {
    $query = $db->createQuery()
        ->select($db->quoteName('id'))
        ->from($db->quoteName($table))
        ->where($db->quoteName($column) . ' = :value')
        ->bind(':value', $value);

    foreach ($where as $name => $id) {
        $query->where($db->quoteName($name) . ' = ' . (int) $id);
    }

    return (int) $db->setQuery($query)->loadResult();
};

/**
 * @param  array<string, mixed>  $row
 */
$insert = static function (string $table, array $row, string $key = 'id') use ($db): int {
    $object = (object) $row;
    $db->insertObject($table, $object, $key);

    return (int) ($object->{$key} ?? 0);
};

$execute = static function (string $sql) use ($db): void {
    $db->setQuery($sql)->execute();
};

/**
 * @param  array<string, mixed>  $row
 */
$update = static function (string $table, array $row, string $key) use ($db): void {
    $object = (object) $row;
    $db->updateObject($table, $object, $key);
};

/**
 * @param  array<string, mixed>  $row
 */
$insertRow = static function (string $table, array $row, ?string $key = null) use ($db): void {
    $object = (object) $row;
    $db->insertObject($table, $object, $key);
};

$p = $db->getPrefix();

// A new asset under com_content, for a transition; returns its ID.
$asset = static function (string $name, string $title, array $rules) use ($db): int {
    $table = new Asset($db);

    if ($table->loadByName($name)) {
        $table->rules = json_encode($rules, JSON_THROW_ON_ERROR);
        $table->store();

        return (int) $table->id;
    }

    $parent = new Asset($db);
    $parent->loadByName('com_content');
    $table->setLocation((int) $parent->id, 'last-child');
    $table->bind(['name' => $name, 'title' => $title, 'rules' => json_encode($rules)]);

    if (!$table->check() || !$table->store()) {
        throw new RuntimeException('Asset ' . $name);
    }

    return (int) $table->id;
};

// Workflows on for articles.
$content = $db->setQuery("SELECT extension_id, params FROM {$p}extensions WHERE element = 'com_content' AND type = 'component'")->loadObject();
$params  = new Registry($content->params);
$params->set('workflow_enabled', 1);
$params->set('save_history', 1);
$update('#__extensions', ['extension_id' => $content->extension_id, 'params' => $params->toString()], 'extension_id');

// The workflow, its stages and its transitions.
$workflowId = $find('#__workflows', 'Revision [test]') ?: $insert('#__workflows', [
    'asset_id' => 0, 'published' => 1, 'title' => 'Revision [test]', 'description' => '',
    'extension' => 'com_content.article', 'default' => 0, 'ordering' => 2,
    'created' => $now, 'created_by' => 0, 'modified' => $now, 'modified_by' => 0,
]);

$stages = [];

foreach (['Draft' => 1, 'Published' => 0, 'Revision Draft' => 0, 'Revision Review' => 0] as $title => $default) {
    $stages[$title] = $find('#__workflow_stages', $title, ['workflow_id' => $workflowId]) ?: $insert('#__workflow_stages', [
        'asset_id' => 0, 'ordering' => \count($stages) + 1, 'workflow_id' => $workflowId, 'published' => 1,
        'title' => $title, 'description' => '', 'default' => $default,
    ]);
}

$basicStage = (int) $db->setQuery("SELECT id FROM {$p}workflow_stages WHERE workflow_id = 1")->loadResult();

$authors     = ['core.execute.transition' => ['3' => 1, '5' => 1, '6' => 1]];
$publishers  = ['core.execute.transition' => ['5' => 1, '6' => 1]];
$S           = $stages;
$revision    = static fn (string $category): array => ['publishing' => '', 'revision_category' => $category];
$transitions = [
    'Publish [test]'          => [$workflowId, $S['Draft'], $S['Published'], ['publishing' => '1'], $publishers],
    'Start revision [test]'   => [$workflowId, $S['Published'], $S['Revision Draft'], $revision('draft'), $authors],
    'Submit revision [test]'  => [$workflowId, $S['Revision Draft'], $S['Revision Review'], $revision('review'), $authors],
    'Back to draft [test]'    => [$workflowId, $S['Revision Review'], $S['Revision Draft'], $revision('draft'), $publishers],
    'Approve revision [test]' => [$workflowId, $S['Revision Review'], $S['Published'], $revision('approved'), $publishers],
    'Discard revision [test]' => [$workflowId, -1, $S['Draft'], ['publishing' => '-2'], $publishers],
    'Start revision [basic]'  => [1, $basicStage, $basicStage, $revision('draft'), $publishers],
    // An ordinary publishing transition from Review: it may not publish a revision draft.
    'Force publish [test]'    => [$workflowId, $S['Revision Review'], $S['Published'], ['publishing' => '1'], $publishers],
];

$transitionIds = [];

foreach ($transitions as $title => [$workflow, $from, $to, $options, $rules]) {
    $id = $find('#__workflow_transitions', $title, ['workflow_id' => $workflow]);

    if ($id === 0) {
        $id = $insert('#__workflow_transitions', [
            'asset_id' => 0, 'ordering' => 10 + \count($transitionIds), 'workflow_id' => $workflow, 'published' => 1,
            'title' => $title, 'description' => '', 'from_stage_id' => $from, 'to_stage_id' => $to,
            'options' => json_encode($options),
        ]);
    }

    $assetId = $asset('com_content.transition.' . $id, $title, $rules);
    $update('#__workflow_transitions', ['id' => $id, 'options' => json_encode($options), 'asset_id' => $assetId], 'id');

    $transitionIds[$title] = $id;
}

// The categories. Authors may not edit their own articles in Manual and Review.
$noEditOwn = ['core.edit.own' => ['3' => 0]];

$category = static function (string $title, int $parentId, array $params, array $rules = []) use ($db, $find, $update): int {
    $id = $find('#__categories', $title, ['parent_id' => $parentId]);

    if ($id === 0) {
        $table = new Category($db);
        $table->setLocation($parentId, 'last-child');
        $table->bind([
            'title'       => $title,
            'alias'       => strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $title), '-')),
            'extension'   => 'com_content',
            'published'   => 1,
            'access'      => 1,
            'language'    => '*',
            'description' => '',
            'params'      => json_encode($params),
            'metadata'    => '{}',
            'rules'       => $rules,
        ]);

        if (!$table->check() || !$table->store()) {
            throw new RuntimeException('Category ' . $title);
        }

        $table->rebuildPath($table->id);
        $id = (int) $table->id;
    }

    // The rules again, for a category made before.
    $assetId = (int) $db->setQuery('SELECT asset_id FROM ' . $db->quoteName('#__categories') . ' WHERE id = ' . $id)->loadResult();
    $update('#__assets', ['id' => $assetId, 'rules' => json_encode((object) $rules)], 'id');

    return $id;
};

$root       = $category('Revision [test]', 1, ['workflow_id' => (string) $workflowId]);
$categories = [
    'Revision' => $root,
    'Manual'   => $category('Manual [test]', $root, ['workflow_id' => 'inherit'], $noEditOwn),
    'Draft'    => $category('Revision Draft [test]', $root, ['workflow_id' => 'inherit']),
    'Review'   => $category('Revision Review [test]', $root, ['workflow_id' => 'inherit'], $noEditOwn),
    'Other'    => $category('Other [test]', 1, ['workflow_id' => 'use_default']),
];

// The users.
$users = [];

foreach (['author' => 3, 'author2' => 3, 'publisher' => 5] as $username => $group) {
    $id = $find('#__users', $username, [], 'username');

    if ($id === 0) {
        $id = $insert('#__users', [
            'name' => ucfirst($username) . ' [test]', 'username' => $username, 'email' => $username . '@example.invalid',
            'password' => password_hash($password, PASSWORD_BCRYPT), 'block' => 0, 'sendEmail' => 0,
            'registerDate' => $now, 'params' => '{}', 'activation' => '', 'requireReset' => 0,
        ]);
        $insertRow('#__user_usergroup_map', ['user_id' => $id, 'group_id' => $group]);
    }

    $users[$username] = $id;
}

// Restricted FS jails Authors (directly in group 3; it does not look at inherited groups).
$execute("UPDATE {$p}extensions SET enabled = 1, params = '{\"jail_usergroups\":[\"3\"],\"mask_usernames\":\"0\",\"thumbs\":\"0\"}'"
    . " WHERE type = 'plugin' AND folder = 'system' AND element = 'restrictedfs'");

// The plugin.
$pluginParams = (new Registry([
    'workflows_included'          => [],
    'workflows_excluded'          => ['1'],
    'revision_draft_category_id'  => (string) $categories['Draft'],
    'revision_review_category_id' => (string) $categories['Review'],
    'revise_groups'               => [],
    'revise_others_groups'        => [],
    'revise_language'             => '',
    'lock_original'               => '1',
    'on_conflict'                 => 'confirm',
    'copy_restricted_images'      => '1',
    'replace_edit_link'           => '1',
]))->toString();

$query = $db->createQuery()
    ->update($db->quoteName('#__extensions'))
    ->set($db->quoteName('enabled') . ' = 1')
    ->set($db->quoteName('params') . ' = :params')
    ->where($db->quoteName('type') . " = 'plugin'")
    ->where($db->quoteName('folder') . " = 'workflow'")
    ->where($db->quoteName('element') . " = 'revision'")
    ->bind(':params', $pluginParams, ParameterType::STRING);
$db->setQuery($query)->execute();

// Content - Revision: the Revise button and no Edit link on the article pages.
$execute("UPDATE {$p}extensions SET enabled = 1 WHERE type = 'plugin' AND folder = 'content' AND element = 'revision'");

// A tag and a custom field.
$tagId = $find('#__tags', 'revision-tag-test', [], 'alias');

if ($tagId === 0) {
    // The console application does not register the components' namespaces.
    require_once JPATH_ADMINISTRATOR . '/components/com_tags/src/Table/TagTable.php';

    $tag = new \Joomla\Component\Tags\Administrator\Table\TagTable($db);
    $tag->setLocation(1, 'last-child');
    $tag->bind([
        'title' => 'Revision tag [test]', 'alias' => 'revision-tag-test', 'published' => 1, 'access' => 1, 'language' => '*',
        'description' => '', 'params' => '{}', 'metadata' => '{}', 'metadesc' => '', 'metakey' => '', 'images' => '{}', 'urls' => '{}',
        'created_time' => $now, 'modified_time' => $now, 'publish_up' => null, 'publish_down' => null,
    ]);
    $tag->store();
    $tag->rebuildPath($tag->id);
    $tagId = (int) $tag->id;
}

$fieldId = $find('#__fields', 'revision-note', [], 'name') ?: $insert('#__fields', [
    'asset_id' => 0, 'context' => 'com_content.article', 'group_id' => 0, 'title' => 'Revision note [test]', 'name' => 'revision-note',
    'label' => 'Revision note', 'default_value' => '', 'type' => 'text', 'note' => '', 'description' => '', 'state' => 1,
    'required' => 0, 'only_use_in_subform' => 0, 'checked_out' => null, 'checked_out_time' => null, 'ordering' => 0,
    'params' => '{}', 'fieldparams' => '{}', 'language' => '*', 'created_time' => $now, 'created_user_id' => 0,
    'modified_time' => $now, 'modified_by' => 0, 'access' => 1,
]);

// Start the test articles afresh.
$old = $db->setQuery("SELECT id FROM {$p}content WHERE title LIKE '%[test]%'")->loadColumn();

foreach ($old as $id) {
    $id = (int) $id;
    $execute("DELETE FROM {$p}workflow_associations WHERE extension = 'com_content.article' AND item_id = {$id}");
    $execute("DELETE FROM {$p}contentitem_tag_map WHERE type_alias = 'com_content.article' AND content_item_id = {$id}");
    $execute("DELETE FROM {$p}ucm_content WHERE core_type_alias = 'com_content.article' AND core_content_item_id = {$id}");
    $execute("DELETE FROM {$p}fields_values WHERE item_id = '{$id}'");
    $execute("DELETE FROM {$p}history WHERE item_id = 'com_content.article.{$id}'");
    $execute("DELETE FROM {$p}content_frontpage WHERE content_id = {$id}");
    $execute("DELETE FROM {$p}assets WHERE name = 'com_content.article.{$id}'");
    $execute("DELETE FROM {$p}content WHERE id = {$id}");
}

$execute("DELETE FROM {$p}workflow_revisions");

$removeTree = static function (string $dir) use (&$removeTree): void {
    foreach (glob($dir . '/*') ?: [] as $entry) {
        is_dir($entry) ? $removeTree($entry) : unlink($entry);
    }

    rmdir($dir);
};

foreach (glob($site . '/images/users/*/revision-*', GLOB_ONLYDIR) ?: [] as $dir) {
    $removeTree($dir);
}

// The test articles.
$article = static function (string $title, int $catid, int $author, int $stage, array $extra = []) use ($insert, $insertRow, $now): int {
    $alias = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $title), '-'));
    $id    = $insert('#__content', array_merge([
        'asset_id' => 0, 'title' => $title, 'alias' => $alias, 'introtext' => '<p>' . $title . '</p>', 'fulltext' => '',
        'state' => 1, 'catid' => $catid, 'created' => $now, 'created_by' => $author, 'created_by_alias' => '',
        'modified' => $now, 'modified_by' => $author, 'checked_out' => null, 'checked_out_time' => null,
        'publish_up' => $now, 'publish_down' => null, 'images' => '{}', 'urls' => '{}',
        'attribs' => '{}', 'version' => 1, 'ordering' => 0, 'metakey' => '', 'metadesc' => '', 'access' => 1,
        'hits' => 0, 'metadata' => '{"robots":"","author":"","rights":""}', 'featured' => 0, 'language' => '*', 'note' => '',
    ], $extra));

    $insertRow('#__workflow_associations', ['item_id' => $id, 'stage_id' => $stage, 'extension' => 'com_content.article']);

    // One version, as a save in the editor would have made.
    $data = json_encode(array_merge(['id' => $id, 'title' => $title, 'catid' => $catid, 'alias' => $alias], $extra));
    $insertRow('#__history', [
        'item_id' => 'com_content.article.' . $id, 'version_note' => 'created [test]', 'save_date' => $now, 'editor_user_id' => $author,
        'character_count' => \strlen((string) $data), 'sha1_hash' => sha1((string) $data), 'version_data' => $data,
        'keep_forever' => 0, 'is_current' => 1, 'is_legacy' => 0,
    ], 'version_id');

    return $id;
};

$images = json_encode([
    'image_intro'            => 'images/headers/blue-flower.jpg#joomlaImage://local-images/headers/blue-flower.jpg?width=700&height=180',
    'image_intro_alt'        => 'Blue flower',
    'float_intro'            => '',
    'image_intro_caption'    => '',
    'image_fulltext'         => 'images/headers/walden-pond.jpg#joomlaImage://local-images/headers/walden-pond.jpg?width=700&height=180',
    'image_fulltext_alt'     => 'Walden pond',
    'float_fulltext'         => '',
    'image_fulltext_caption' => '',
]);

$articles = [
    'main' => $article('Revision article [test]', $categories['Manual'], $users['author'], $stages['Published'], [
        'images'    => $images,
        'featured'  => 1,
        'introtext' => '<p>The original intro. <img src="images/joomla_black.png" alt="Joomla" width="225" height="50" '
            . 'loading="lazy" data-path="local-images:/joomla_black.png"></p>',
        'fulltext'  => '<p>The original full text, with <a href="images/powered_by.png">a link to a file</a> and '
            . '<img src="https://www.joomla.org/images/logo.png" alt="external"></p>',
    ]),
    'conflict' => $article('Conflict article [test]', $categories['Manual'], $users['author'], $stages['Published']),
    'author2'  => $article('Author2 article [test]', $categories['Manual'], $users['author2'], $stages['Published']),
    'other'    => $article('Other article [test]', $categories['Other'], $users['author'], $basicStage),
];

$insertRow('#__content_frontpage', ['content_id' => $articles['main'], 'ordering' => 1, 'featured_up' => null, 'featured_down' => null]);
$insertRow('#__contentitem_tag_map', [
    'type_alias' => 'com_content.article', 'core_content_id' => 0, 'content_item_id' => $articles['main'], 'tag_id' => $tagId,
    'tag_date' => $now, 'type_id' => 1,
]);
$insertRow('#__fields_values', ['field_id' => $fieldId, 'item_id' => (string) $articles['main'], 'value' => 'original note']);

// The article layout override of 1.2 is replaced by Content - Revision: take it away, so
// the specs see what a site without it sees.
$override = $site . '/templates/cassiopeia/html/com_content/article/default.php';

if (is_file($override) && str_contains((string) file_get_contents($override), 'onWorkflowRevisionButton')) {
    unlink($override);
}

echo json_encode([
    'workflow'    => $workflowId,
    'stages'      => $stages,
    'categories'  => $categories,
    'transitions' => $transitionIds,
    'users'       => $users,
    'articles'    => $articles,
    'tag'         => $tagId,
    'field'       => $fieldId,
], JSON_PRETTY_PRINT) . "\n";
