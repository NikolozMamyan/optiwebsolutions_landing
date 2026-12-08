<?php

namespace App\Service;

use App\Entity\Project;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Stocke les maquettes clients hors du dossier public (var/projects/{token}) et les sert fichier par fichier. */
final class ProjectStorage
{
    public const MIME_TYPES = [
        'html' => 'text/html; charset=UTF-8', 'htm' => 'text/html; charset=UTF-8', 'css' => 'text/css; charset=UTF-8',
        'js' => 'text/javascript; charset=UTF-8', 'mjs' => 'text/javascript; charset=UTF-8', 'json' => 'application/json',
        'map' => 'application/json', 'txt' => 'text/plain; charset=UTF-8', 'xml' => 'application/xml', 'svg' => 'image/svg+xml',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'avif' => 'image/avif', 'ico' => 'image/x-icon', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf',
        'otf' => 'font/otf', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'pdf' => 'application/pdf',
    ];
    private const MAX_FILES = 2000;
    private const MAX_BYTES = 200 * 1024 * 1024;

    private readonly Filesystem $filesystem;
    private readonly string $root;

    public function __construct(#[Autowire('%kernel.project_dir%/var/projects')] string $root)
    {
        $this->filesystem = new Filesystem();
        $this->root = rtrim(str_replace('\\', '/', $root), '/');
    }

    /**
     * Remplace l'intégralité des fichiers du projet par l'envoi (une archive ZIP ou des fichiers isolés).
     *
     * @param UploadedFile[] $uploads
     * @return string[] erreurs
     */
    public function store(Project $project, array $uploads): array
    {
        $uploads = array_values(array_filter($uploads, fn ($file) => $file instanceof UploadedFile));
        if (!$uploads) return ['Ajoutez une archive ZIP ou les fichiers de la maquette.'];
        foreach ($uploads as $upload) {
            if (!$upload->isValid()) return ['Envoi impossible : '.$upload->getErrorMessage()];
        }

        $files = count($uploads) === 1 && strtolower($uploads[0]->getClientOriginalExtension()) === 'zip'
            ? $this->readZip($uploads[0]->getPathname())
            : array_map(fn (UploadedFile $file) => ['path' => $this->normalize($file->getClientOriginalPath()), 'source' => $file->getPathname()], $uploads);
        if (is_string($files)) return [$files];

        $files = array_values(array_filter($files, fn (array $file) => $file['path'] !== null && isset(self::MIME_TYPES[$this->extension($file['path'])])));
        if (!$files) return ['Aucun fichier exploitable (HTML, CSS, JS, images, polices…) dans cet envoi.'];
        if (count($files) > self::MAX_FILES) return ['Trop de fichiers dans cet envoi (maximum '.self::MAX_FILES.').'];

        $files = $this->stripCommonRoot($files);
        $entry = $this->entryFile(array_column($files, 'path'));
        if (!$entry) return ['La maquette doit contenir au moins un fichier .html (idéalement index.html).'];

        $temporary = $this->root.'/.upload-'.bin2hex(random_bytes(6));
        try {
            foreach ($files as $file) {
                $target = $temporary.'/'.$file['path'];
                if (isset($file['contents'])) {
                    $this->filesystem->dumpFile($target, $file['contents']);
                } else {
                    $this->filesystem->copy($file['source'], $target, true);
                }
            }
            $this->filesystem->remove($this->directory($project));
            $this->filesystem->rename($temporary, $this->directory($project));
        } catch (\Throwable $exception) {
            $this->filesystem->remove($temporary);

            return ['Les fichiers n’ont pas pu être enregistrés sur le serveur.'];
        }
        $project->setFiles($entry, count($files));

        return [];
    }

    public function resolve(Project $project, string $path): ?string
    {
        $path = $path === '' ? $project->getEntryFile() : $this->normalize($path);
        if ($path === null) return null;
        $file = $this->directory($project).'/'.$path;
        if (is_dir($file)) $file .= '/index.html';

        return is_file($file) && isset(self::MIME_TYPES[$this->extension($file)]) ? $file : null;
    }

    public function mimeType(string $file): string
    {
        return self::MIME_TYPES[$this->extension($file)];
    }

    public function delete(Project $project): void
    {
        $this->filesystem->remove($this->directory($project));
    }

    private function directory(Project $project): string
    {
        return $this->root.'/'.$project->getToken();
    }

    /** @return list<array{path: ?string, contents: string}>|string */
    private function readZip(string $archive): array|string
    {
        $zip = new \ZipArchive();
        if ($zip->open($archive) !== true) return 'L’archive ZIP est illisible.';
        if ($zip->numFiles > self::MAX_FILES * 2) return 'L’archive contient trop de fichiers.';
        $files = [];
        $bytes = 0;
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $stat = $zip->statIndex($index);
            $name = str_replace('\\', '/', $stat['name']);
            if (str_ends_with($name, '/') || str_starts_with($name, '__MACOSX/')) continue;
            $path = $this->normalize($name);
            if ($path === null || !isset(self::MIME_TYPES[$this->extension($path)])) continue;
            $bytes += $stat['size'];
            if ($bytes > self::MAX_BYTES) return 'L’archive décompressée dépasse 200 Mo.';
            $contents = $zip->getFromIndex($index);
            if ($contents === false) return 'Le fichier « '.$name.' » de l’archive est illisible.';
            $files[] = ['path' => $path, 'contents' => $contents];
        }
        $zip->close();

        return $files;
    }

    /** Chemin relatif sûr : pas de « .. », pas de fichiers cachés, pas de chemin absolu. */
    private function normalize(string $path): ?string
    {
        $segments = array_filter(explode('/', str_replace('\\', '/', $path)), fn (string $segment) => $segment !== '' && $segment !== '.');
        foreach ($segments as $segment) {
            if ($segment === '..' || str_starts_with($segment, '.') || str_contains($segment, ':') || preg_match('/[\x00-\x1f]/', $segment)) return null;
        }

        return $segments ? implode('/', $segments) : null;
    }

    /** Une archive « mon-site.zip » contenant uniquement « mon-site/… » est remontée d'un niveau. */
    private function stripCommonRoot(array $files): array
    {
        while (true) {
            $roots = array_unique(array_map(fn (array $file) => str_contains($file['path'], '/') ? strstr($file['path'], '/', true) : null, $files));
            if (count($roots) !== 1 || $roots[array_key_first($roots)] === null) return $files;
            $files = array_map(fn (array $file) => ['path' => substr(strstr($file['path'], '/'), 1)] + $file, $files);
        }
    }

    private function entryFile(array $paths): ?string
    {
        if (in_array('index.html', $paths, true)) return 'index.html';
        $pages = array_values(array_filter($paths, fn (string $path) => in_array($this->extension($path), ['html', 'htm'], true)));
        usort($pages, fn (string $a, string $b) => [substr_count($a, '/'), $a] <=> [substr_count($b, '/'), $b]);

        return $pages[0] ?? null;
    }

    private function extension(string $path): string
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION));
    }
}
