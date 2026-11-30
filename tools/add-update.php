<?php

/**
 * Add the release just built to updates.xml, the plugin's update server.
 *
 *   php tools/add-update.php build/plg_workflow_category-1.0.0.zip
 *
 * The release workflow runs this after the build and commits updates.xml to main,
 * which Joomla reads through raw.githubusercontent.com (the <updateservers> URL in the
 * manifest). The download URL is the zip attached to the GitHub release of the tag
 * v<version>; its SHA-512 lets Joomla check the download.
 *
 * Every release stays in the file, newest first: Joomla picks the newest one that fits
 * the site's Joomla version.
 */

declare(strict_types=1);

$root    = \dirname(__DIR__);
$package = $argv[1] ?? '';

if ($package === '' || !is_file($package)) {
    fwrite(STDERR, "Usage: php tools/add-update.php <package zip>\n");
    exit(1);
}

$manifestFiles = glob($root . '/src/*.xml') ?: [];
$manifest      = \count($manifestFiles) === 1 ? simplexml_load_file($manifestFiles[0]) : false;

if ($manifest === false) {
    fwrite(STDERR, "Cannot read the manifest.\n");
    exit(1);
}

$name    = trim((string) $manifest->name);
$version = trim((string) $manifest->version);
$group   = (string) $manifest['group'];
$element = '';

foreach ($manifest->files->folder as $folder) {
    if ((string) $folder['plugin'] !== '') {
        $element = (string) $folder['plugin'];
    }
}

$updatesFile = $root . '/updates.xml';
$document    = new DOMDocument('1.0', 'UTF-8');

$document->preserveWhiteSpace = false;
$document->formatOutput       = true;

if (!$document->load($updatesFile, LIBXML_NONET)) {
    fwrite(STDERR, "Cannot read updates.xml.\n");
    exit(1);
}

$updates = $document->documentElement;

if ($updates === null) {
    fwrite(STDERR, "updates.xml has no <updates>.\n");
    exit(1);
}

$xpath = new DOMXPath($document);

foreach ($xpath->query('/updates/update[version="' . $version . '"]') ?: [] as $existing) {
    if ($existing instanceof DOMNode && $existing->parentNode !== null) {
        $existing->parentNode->removeChild($existing);
    }
}

$repository = 'https://github.com/HermanPeeren/' . $name;
$fields     = [
    'name'        => trim((string) $manifest->name),
    'description' => 'Workflow plugin ' . $name . ' ' . $version,
    'element'     => $element,
    'type'        => 'plugin',
    'folder'      => $group,
    'client'      => 'site',
    'version'     => $version,
    'infourl'     => $repository . '/releases/tag/v' . $version,
];

$update = $document->createElement('update');

foreach ($fields as $tag => $value) {
    $node = $document->createElement($tag);
    $node->appendChild($document->createTextNode($value));
    $update->appendChild($node);
}

$infourl = $update->getElementsByTagName('infourl')->item(0);

if ($infourl instanceof DOMElement) {
    $infourl->setAttribute('title', $name);
}

$downloads = $document->createElement('downloads');
$download  = $document->createElement('downloadurl');
$download->setAttribute('type', 'full');
$download->setAttribute('format', 'zip');
$download->appendChild($document->createTextNode($repository . '/releases/download/v' . $version . '/' . basename($package)));
$downloads->appendChild($download);
$update->appendChild($downloads);

$sha512 = $document->createElement('sha512');
$sha512->appendChild($document->createTextNode((string) hash_file('sha512', $package)));
$update->appendChild($sha512);

$tags = $document->createElement('tags');
$tags->appendChild($document->createElement('tag', 'stable'));
$update->appendChild($tags);

$platform = $document->createElement('targetplatform');
$platform->setAttribute('name', 'joomla');
$platform->setAttribute('version', '6\.[1-9]');
$update->appendChild($platform);

$php = $document->createElement('php_minimum', '8.3');
$update->appendChild($php);

// Newest first.
$first = null;

foreach ($updates->childNodes as $child) {
    if ($child instanceof DOMElement && $child->tagName === 'update') {
        $first = $child;
        break;
    }
}

$updates->insertBefore($update, $first);

// Once more through the parser, so the new entry is indented like the rest.
$pretty = new DOMDocument('1.0', 'UTF-8');

$pretty->preserveWhiteSpace = false;
$pretty->formatOutput       = true;

$pretty->loadXML(preg_replace('/>\s+</', '><', (string) $document->saveXML()) ?? '', LIBXML_NONET);

if ($pretty->save($updatesFile) === false) {
    fwrite(STDERR, "Cannot write updates.xml.\n");
    exit(1);
}

echo "updates.xml: {$name} {$version}\n";
