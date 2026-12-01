<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$inventories = [];

foreach (['en', 'ru'] as $locale) {
    $directory = $root . '/docs/' . $locale;
    if (!is_dir($directory)) {
        throw new RuntimeException('Documentation locale directory is missing: docs/' . $locale);
    }

    $documents = [];
    $linksByPath = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
        if (!$file instanceof SplFileInfo) {
            throw new RuntimeException('Documentation iterator returned an unsupported entry.');
        }
        if (!$file->isFile() || $file->getExtension() !== 'md') {
            continue;
        }
        $path = substr($file->getPathname(), strlen($directory) + 1);
        $contents = file_get_contents($file->getPathname());
        if (!is_string($contents)) {
            throw new RuntimeException('Cannot read docs/' . $locale . '/' . $path);
        }
        if (preg_match('/\A---\Rdoc_id: ([a-z0-9._-]+)\Rcontract_revision: ([0-9]+)\R---\R/', $contents, $match) !== 1) {
            throw new RuntimeException('Invalid documentation frontmatter: docs/' . $locale . '/' . $path);
        }
        $documents[$path] = ['id' => $match[1], 'revision' => (int) $match[2]];
        $linksByPath[$path] = [];

        foreach (localMarkdownLinks($contents) as $link) {
            [$targetLink] = explode('#', $link, 2);
            if ($targetLink === '' || !str_ends_with($targetLink, '.md')) {
                continue;
            }
            $target = realpath($file->getPath() . '/' . rawurldecode($targetLink));
            if ($target === false || !str_starts_with($target, $root . '/')) {
                throw new RuntimeException('Broken local link in docs/' . $locale . '/' . $path . ': ' . $link);
            }
            if (str_starts_with($target, $directory . '/')) {
                $linksByPath[$path][] = substr($target, strlen($directory) + 1);
            }
            assertAnchor($target, $link, 'docs/' . $locale . '/' . $path);
        }
    }

    ksort($documents);
    if (!isset($documents['README.md'])) {
        throw new RuntimeException('docs/' . $locale . '/README.md is missing.');
    }

    $reachable = ['README.md' => true];
    $queue = ['README.md'];

    while ($queue !== []) {
        $source = array_shift($queue);
        foreach ($linksByPath[$source] ?? [] as $target) {
            if (!isset($documents[$target])) {
                throw new RuntimeException('Untracked locale document: docs/' . $locale . '/' . $target);
            }
            if (isset($reachable[$target])) {
                continue;
            }
            $reachable[$target] = true;
            $queue[] = $target;
        }
    }
    $orphaned = array_values(array_diff(array_keys($documents), array_keys($reachable)));
    if ($orphaned !== []) {
        throw new RuntimeException('Unreachable docs/' . $locale . ' documents: ' . implode(', ', $orphaned));
    }
    $inventories[$locale] = $documents;
}

if ($inventories['en'] !== $inventories['ru']) {
    throw new RuntimeException('EN/RU document paths, IDs, or contract revisions differ.');
}

foreach (['README.md' => 'README.ru.md', 'README.ru.md' => 'README.md'] as $readme => $pair) {
    $contents = file_get_contents($root . '/' . $readme);
    if (!is_string($contents)) {
        throw new RuntimeException($readme . ' is missing.');
    }
    if (!str_contains($contents, '(' . $pair . ')')) {
        throw new RuntimeException($readme . ' does not link its language pair.');
    }
    $locale = $readme === 'README.md' ? 'en' : 'ru';
    if (!str_contains($contents, '(docs/' . $locale . '/README.md)')) {
        throw new RuntimeException($readme . ' does not link its documentation index.');
    }
    assertDocumentLinks($root, $readme, $contents);
}

foreach (['AGENTS.md', 'CHANGELOG.md', 'resources/skills/class-discovery-integration/SKILL.md'] as $document) {
    $contents = file_get_contents($root . '/' . $document);
    if (!is_string($contents)) {
        throw new RuntimeException($document . ' is missing.');
    }
    assertDocumentLinks($root, $document, $contents);
}

$sharedReference = new DirectoryIterator($root . '/docs/reference');
foreach ($sharedReference as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'md') {
        continue;
    }
    $document = 'docs/reference/' . $file->getFilename();
    $contents = file_get_contents($file->getPathname());
    if (!is_string($contents)) {
        throw new RuntimeException('Cannot read ' . $document);
    }
    assertDocumentLinks($root, $document, $contents);
}

fwrite(STDOUT, sprintf(
    "Documentation parity, reachability, links, and anchors are valid (%d paired documents).\n",
    count($inventories['en']),
));

/** @return list<string> */
function localMarkdownLinks(string $contents): array
{
    preg_match_all('/\[[^]]*]\(([^)]+)\)/', $contents, $matches);

    return array_values(array_filter(
        $matches[1],
        static fn(string $link): bool => preg_match('~^(?:[a-z]+:|//)~i', $link) !== 1,
    ));
}

function assertDocumentLinks(string $root, string $document, string $contents): void
{
    foreach (localMarkdownLinks($contents) as $link) {
        if (str_starts_with($link, '#')) {
            assertAnchor($root . '/' . $document, $link, $document);

            continue;
        }
        [$targetLink] = explode('#', $link, 2);
        $target = realpath(dirname($root . '/' . $document) . '/' . rawurldecode($targetLink));
        if ($target === false || !str_starts_with($target, $root . '/')) {
            throw new RuntimeException('Broken local link in ' . $document . ': ' . $link);
        }
        assertAnchor($target, $link, $document);
    }
}

function assertAnchor(string $target, string $link, string $source): void
{
    $parts = explode('#', $link, 2);
    $anchor = $parts[1] ?? null;
    if ($anchor === null || $anchor === '' || !is_file($target)) {
        return;
    }
    $contents = file_get_contents($target);
    if (!is_string($contents) || !isset(headingAnchors($contents)[rawurldecode($anchor)])) {
        throw new RuntimeException('Broken local anchor in ' . $source . ': ' . $link);
    }
}

/** @return array<string, true> */
function headingAnchors(string $contents): array
{
    preg_match_all('/^#{1,6}\h+(.+?)\h*#*\h*$/mu', $contents, $matches);
    $anchors = [];
    $counts = [];
    foreach ($matches[1] as $heading) {
        $plain = preg_replace('/\[([^]]+)]\([^)]+\)|[`*_~]/u', '$1', $heading) ?? $heading;
        $lower = function_exists('mb_strtolower') ? mb_strtolower($plain, 'UTF-8') : strtolower($plain);
        $slug = preg_replace('/[^\p{L}\p{N}\s_-]/u', '', $lower) ?? '';
        $slug = trim((string) preg_replace('/\s+/u', '-', $slug), '-');
        $count = $counts[$slug] ?? 0;
        $counts[$slug] = $count + 1;
        $anchors[$count === 0 ? $slug : $slug . '-' . $count] = true;
    }

    return $anchors;
}
