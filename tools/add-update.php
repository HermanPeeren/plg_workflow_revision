<?php

/**
 * Add the release just built to updates.xml, the package's update server.
 *
 *   php tools/add-update.php build/pkg_workflow_revision-1.3.0.zip
 *
 * The release workflow runs this after the build and commits updates.xml to main,
 * which Joomla reads through raw.githubusercontent.com (the <updateservers> URL in the
 * manifest). The download URL is the zip attached to the GitHub release of the tag
 * v<version>; its SHA-512 lets Joomla check the download.
 *
 * Every release stays in the file, newest first: Joomla picks the newest one that fits
 * the site's Joomla version.
 *
 * Two entries per release, with the same zip: one for the package, and one for the plugin
 * Workflow - Revision, which up to 1.2.0 was installed on its own with this update server.
 * Such a site sees the plugin's update, and installing it installs the package.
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

$name       = trim((string) $manifest->name);
$version    = trim((string) $manifest->version);
$repository = 'https://github.com/HermanPeeren/plg_workflow_revision';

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

$entries = [
    [
        'name'        => $name,
        'description' => 'Workflow - Revision (package) ' . $version,
        'element'     => $name,
        'type'        => 'package',
        'folder'      => '',
    ],
    [
        'name'        => 'plg_workflow_revision',
        'description' => 'Workflow plugin plg_workflow_revision ' . $version . ', as part of the package ' . $name,
        'element'     => 'revision',
        'type'        => 'plugin',
        'folder'      => 'workflow',
    ],
];

// Newest first: before the first entry there is.
$first = null;

foreach ($updates->childNodes as $child) {
    if ($child instanceof DOMElement && $child->tagName === 'update') {
        $first = $child;
        break;
    }
}

$hash = (string) hash_file('sha512', $package);

foreach ($entries as $entry) {
    $fields = $entry + [
        'client'  => 'site',
        'version' => $version,
        'infourl' => $repository . '/releases/tag/v' . $version,
    ];

    if ($fields['folder'] === '') {
        unset($fields['folder']);
    }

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
    $sha512->appendChild($document->createTextNode($hash));
    $update->appendChild($sha512);

    $tags = $document->createElement('tags');
    $tags->appendChild($document->createElement('tag', 'stable'));
    $update->appendChild($tags);

    $platform = $document->createElement('targetplatform');
    $platform->setAttribute('name', 'joomla');
    $platform->setAttribute('version', '6\.[1-9]');
    $update->appendChild($platform);

    $update->appendChild($document->createElement('php_minimum', '8.3'));

    $updates->insertBefore($update, $first);
}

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
