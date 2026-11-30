<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Media;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The local media files an item refers to, and rewriting those references.
 *
 * References are found in:
 *
 * - the images JSON (image_intro, image_fulltext, and any other string in it), in Joomla's
 *   media field format "images/a.jpg#joomlaImage://local-images/a.jpg?width=..&height=..";
 * - HTML (introtext, fulltext): the attributes src, srcset, href, poster and data, and
 *   data-path ("local-images:/a.jpg", added by the media manager's insert).
 *
 * A reference is local when it is a relative path, a path from the site's root
 * ("/joomla/images/a.jpg") or a URL of the site itself, under one of the top folders of
 * the local filesystem plugin ("images" by default). Everything else (other sites, data:
 * URIs, paths with "..") is left alone.
 *
 * Paths are handled decoded ("images/my photo.jpg"); a rewritten reference keeps the form
 * of the one it replaces (relative, from the root, or a full URL; URL-encoded or not).
 *
 * Plain PHP, no Joomla: unit-tested on its own.
 */
final class MediaPaths
{
	private const HTML_ATTRIBUTES = 'src|srcset|href|poster|data|data-path';

	/** @var list<string> */
	private array $roots;

	private string $rootUrl;

	private string $rootPath;

	/**
	 * @param   list<string>  $roots     The local filesystem's top folders: ['images', 'files']
	 * @param   string        $rootUrl   The site's URL: "http://localhost/joomla/"
	 * @param   string        $rootPath  The site's path on the host: "/joomla" ("" at the top)
	 */
	public function __construct(array $roots, string $rootUrl = '', string $rootPath = '')
	{
		$clean = [];

		foreach ($roots as $root) {
			$root = trim(str_replace('\\', '/', (string) $root), '/');

			if ($root !== '' && !str_contains('/' . $root . '/', '/../')) {
				$clean[] = $root;
			}
		}

		$this->roots    = $clean !== [] ? $clean : ['images'];
		$this->rootUrl  = rtrim($rootUrl, '/') . '/';
		$this->rootPath = rtrim($rootPath, '/');
	}

	/**
	 * The local file a reference points to: a decoded path from the site root, or null.
	 */
	public function localPath(string $reference): ?string
	{
		[$prefix, $path] = $this->split($reference);

		return $prefix === null ? null : $path;
	}

	/**
	 * Is this path inside this folder (or the folder itself)?
	 */
	public static function isInside(string $path, string $folder): bool
	{
		$folder = trim($folder, '/');

		return $folder !== '' && ($path === $folder || str_starts_with($path, $folder . '/'));
	}

	/**
	 * The local files the images JSON refers to.
	 *
	 * @return  list<string>
	 */
	public function referencesInImages(string $json): array
	{
		$paths = [];

		foreach ($this->imageValues($json) as $value) {
			$path = $this->localPath(self::beforeHash($value));

			if ($path !== null) {
				$paths[$path] = $path;
			}
		}

		return array_values($paths);
	}

	/**
	 * The local files HTML refers to.
	 *
	 * @return  list<string>
	 */
	public function referencesInHtml(string $html): array
	{
		$paths = [];

		foreach ($this->attributeValues($html) as [$name, $value]) {
			foreach ($this->urlsOfAttribute($name, $value) as $url) {
				$path = $name === 'data-path' ? $this->adapterPath($url) : $this->localPath($url);

				if ($path !== null) {
					$paths[$path] = $path;
				}
			}
		}

		return array_values($paths);
	}

	/**
	 * The images JSON with these files replaced.
	 *
	 * @param   array<string, string>  $map  Old path => new path (decoded, from the site root)
	 */
	public function rewriteImages(string $json, array $map): string
	{
		if ($map === []) {
			return $json;
		}

		$data = json_decode($json, true);

		if (!\is_array($data)) {
			return $json;
		}

		$changed = false;

		array_walk_recursive($data, function (&$value) use ($map, &$changed): void {
			if (!\is_string($value)) {
				return;
			}

			$new = $this->rewriteMediaValue($value, $map);

			if ($new !== $value) {
				$value   = $new;
				$changed = true;
			}
		});

		if (!$changed) {
			return $json;
		}

		// Encoded as Joomla's Registry does, so the column looks like any other.
		$encoded = json_encode($data);

		return $encoded === false ? $json : $encoded;
	}

	/**
	 * HTML with these files replaced. Only attribute values change; the rest of the HTML
	 * stays byte for byte as it was.
	 *
	 * @param   array<string, string>  $map  Old path => new path (decoded, from the site root)
	 */
	public function rewriteHtml(string $html, array $map): string
	{
		if ($map === [] || $html === '') {
			return $html;
		}

		$pattern = '/(\s(' . self::HTML_ATTRIBUTES . ')\s*=\s*)(["\'])(.*?)\3/is';

		return (string) preg_replace_callback(
			$pattern,
			function (array $match) use ($map): string {
				$name  = strtolower($match[2]);
				$value = htmlspecialchars_decode($match[4], ENT_QUOTES | ENT_HTML5);
				$new   = $name === 'srcset' ? $this->rewriteSrcset($value, $map) : $this->rewriteReference($name, $value, $map);

				if ($new === $value) {
					return $match[0];
				}

				return $match[1] . $match[3] . htmlspecialchars($new, ENT_QUOTES | ENT_HTML5, 'UTF-8', false) . $match[3];
			},
			$html
		);
	}

	/**
	 * A media field value with the file replaced, in the hash too:
	 * "images/a.jpg#joomlaImage://local-images/a.jpg?width=1" →
	 * "images/users/x/a.jpg#joomlaImage://local-images/users/x/a.jpg?width=1".
	 *
	 * @param   array<string, string>  $map  Old path => new path
	 */
	public function rewriteMediaValue(string $value, array $map): string
	{
		$hashPos = strpos($value, '#');
		$url     = $hashPos === false ? $value : substr($value, 0, $hashPos);
		$hash    = $hashPos === false ? '' : substr($value, $hashPos + 1);

		[$prefix, $path] = $this->split($url);

		if ($prefix === null || !isset($map[$path])) {
			return $value;
		}

		// A query ("?v=2") stays with the new path.
		$queryPos = strpos($url, '?');
		$query    = $queryPos === false ? '' : substr($url, $queryPos);
		$newPath  = $map[$path];
		$newUrl   = $prefix . self::encodeLike($queryPos === false ? $url : substr($url, 0, $queryPos), $newPath) . $query;

		if ($hash === '') {
			return $newUrl;
		}

		if (preg_match('#^joomlaImage://[^/]+/[^?]*(\?.*)?$#', $hash, $parts)) {
			[$root, $rest] = array_pad(explode('/', $newPath, 2), 2, '');
			$hash          = 'joomlaImage://local-' . $root . '/' . $rest . ($parts[1] ?? '');
		}

		return $newUrl . '#' . $hash;
	}

	/**
	 * The path of the URL part of a media field value.
	 */
	public static function beforeHash(string $value): string
	{
		$pos = strpos($value, '#');

		return $pos === false ? $value : substr($value, 0, $pos);
	}

	/**
	 * @param   array<string, string>  $map  Old path => new path
	 */
	private function rewriteReference(string $attribute, string $value, array $map): string
	{
		if ($attribute === 'data-path') {
			$path = $this->adapterPath($value);

			if ($path === null || !isset($map[$path])) {
				return $value;
			}

			[$root, $rest] = array_pad(explode('/', $map[$path], 2), 2, '');

			return 'local-' . $root . ':/' . $rest;
		}

		return $this->rewriteMediaValue($value, $map);
	}

	/**
	 * @param   array<string, string>  $map  Old path => new path
	 */
	private function rewriteSrcset(string $value, array $map): string
	{
		$candidates = array_map('trim', explode(',', $value));

		foreach ($candidates as $i => $candidate) {
			$parts = preg_split('/\s+/', $candidate, 2) ?: [''];

			$parts[0]       = $this->rewriteMediaValue($parts[0], $map);
			$candidates[$i] = implode(' ', $parts);
		}

		return implode(', ', $candidates);
	}

	/**
	 * Split a URL into the prefix that stays ("", "/joomla/" or "http://host/joomla/")
	 * and the decoded local path; the prefix is null when the URL is not a local media file.
	 *
	 * @return  array{0: string|null, 1: string}
	 */
	private function split(string $url): array
	{
		$url = trim($url);

		// No query or fragment: a media file is a plain path.
		$url = (string) preg_replace('/[?#].*$/s', '', $url);

		if ($url === '') {
			return [null, ''];
		}

		$prefix = '';

		if ($this->rootUrl !== '/' && stripos($url, $this->rootUrl) === 0) {
			$prefix = substr($url, 0, \strlen($this->rootUrl));
			$url    = substr($url, \strlen($this->rootUrl));
		} elseif (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) || str_starts_with($url, '//')) {
			// Another site, or data:, mailto:, javascript:, ...
			return [null, ''];
		} elseif (str_starts_with($url, '/')) {
			if ($this->rootPath !== '' && !str_starts_with($url, $this->rootPath . '/')) {
				return [null, ''];
			}

			$prefix = $this->rootPath . '/';
			$url    = substr($url, \strlen($prefix));
		}

		$path = self::normalise(rawurldecode($url));

		if ($path === null) {
			return [null, ''];
		}

		foreach ($this->roots as $root) {
			if (self::isInside($path, $root) && $path !== $root) {
				return [$prefix, $path];
			}
		}

		return [null, ''];
	}

	/**
	 * "local-images:/a/b.jpg" → "images/a/b.jpg"
	 */
	private function adapterPath(string $value): ?string
	{
		if (!preg_match('#^local-([^:/]+):/?(.*)$#', trim($value), $match)) {
			return null;
		}

		if (!\in_array($match[1], $this->roots, true)) {
			return null;
		}

		return self::normalise($match[1] . '/' . $match[2]);
	}

	/**
	 * A clean relative path, or null for anything that tries to leave the site.
	 */
	private static function normalise(string $path): ?string
	{
		if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')) {
			return null;
		}

		$segments = [];

		foreach (explode('/', $path) as $segment) {
			if ($segment === '' || $segment === '.') {
				continue;
			}

			if ($segment === '..') {
				return null;
			}

			$segments[] = $segment;
		}

		return $segments === [] ? null : implode('/', $segments);
	}

	/**
	 * The new path, URL-encoded if the old reference was.
	 */
	private static function encodeLike(string $oldUrl, string $newPath): string
	{
		if (!str_contains($oldUrl, '%')) {
			return $newPath;
		}

		return implode('/', array_map('rawurlencode', explode('/', $newPath)));
	}

	/**
	 * The string values of the images JSON.
	 *
	 * @return  list<string>
	 */
	private function imageValues(string $json): array
	{
		$data = json_decode($json, true);

		if (!\is_array($data)) {
			return [];
		}

		$values = [];

		array_walk_recursive($data, static function ($value) use (&$values): void {
			if (\is_string($value) && $value !== '') {
				$values[] = $value;
			}
		});

		return $values;
	}

	/**
	 * Name and (decoded) value of the media attributes in HTML.
	 *
	 * @return  list<array{0: string, 1: string}>
	 */
	private function attributeValues(string $html): array
	{
		if ($html === '' || !preg_match_all('/\s(' . self::HTML_ATTRIBUTES . ')\s*=\s*(["\'])(.*?)\2/is', $html, $matches, PREG_SET_ORDER)) {
			return [];
		}

		$values = [];

		foreach ($matches as $match) {
			$values[] = [strtolower($match[1]), htmlspecialchars_decode($match[3], ENT_QUOTES | ENT_HTML5)];
		}

		return $values;
	}

	/**
	 * The URLs in one attribute value: srcset has several.
	 *
	 * @return  list<string>
	 */
	private function urlsOfAttribute(string $name, string $value): array
	{
		if ($name !== 'srcset') {
			return [self::beforeHash($value)];
		}

		$urls = [];

		foreach (explode(',', $value) as $candidate) {
			$url = (preg_split('/\s+/', trim($candidate), 2) ?: [''])[0];

			if ($url !== '') {
				$urls[] = $url;
			}
		}

		return $urls;
	}
}
