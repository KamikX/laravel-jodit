<?php

namespace Nasirkhan\LaravelJodit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageManagerInterface;
use InvalidArgumentException;
use Nasirkhan\LaravelJodit\Support\InvalidStoragePath;
use Nasirkhan\LaravelJodit\Support\StorageScope;

/**
 * Server-side connector for the Jodit file browser.
 *
 * Handles all actions sent by the Jodit editor's filebrowser / uploader
 * plugins. All files are stored on the configured disk under $basePath.
 *
 * Route: ANY {prefix}/connector  (name: jodit.connector by default)
 */
class JoditConnectorController extends Controller
{
    protected string $disk;

    protected string $basePath;

    public function __construct()
    {
        $this->disk = config('jodit.disk', 'public');
        $this->basePath = config('jodit.base_path', 'jodit');
    }

    // ---------------------------------------------------------------
    // Entry point
    // ---------------------------------------------------------------

    public function handle(Request $request): JsonResponse
    {
        if ($error = $this->resolveInstanceConfig($request)) {
            return $error;
        }

        $action = (string) ($request->input('action') ?: 'files');

        try {
            return match ($action) {
                'files'   => $this->actionFiles($request),
                'folders' => $this->actionFolders($request),
                'upload', 'fileUpload' => $this->actionUpload($request),
                'remove', 'fileRemove', 'folderRemove' => $this->actionRemove($request),
                'rename', 'fileRename', 'folderRename' => $this->actionRename($request),
                'create', 'folderCreate' => $this->actionCreate($request),
                'move', 'fileMove', 'folderMove' => $this->actionMove($request),
                'resize', 'imageResize' => $this->actionResize($request),
                'crop', 'imageCrop' => $this->actionCrop($request),
                default => $this->sourceResponse($this->resolvedPath($request), [], []),
            };
        } catch (InvalidStoragePath $exception) {
            return $this->error($exception->getMessage());
        }
    }

    // ---------------------------------------------------------------
    // Instance configuration resolver
    // ---------------------------------------------------------------

    /**
     * Resolve the signed per-editor storage root. Unsigned overrides are
     * available only when the explicitly configured legacy mode is enabled.
     */
    protected function resolveInstanceConfig(Request $request): ?JsonResponse
    {
        $storageScope = (string) $request->input('storage_scope', '');

        if ($storageScope !== '') {
            try {
                $scope = StorageScope::decode($storageScope);
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage(), 403);
            }

            $this->disk = $scope['disk'];
            $this->basePath = $scope['base_path'];

            return null;
        }

        if (config('jodit.require_storage_scope', true)) {
            return $this->error('A valid storage scope is required.', 403);
        }

        // Per-instance disk — must be one of the configured filesystems
        $requestedDisk = (string) $request->input('disk', '');
        $allowedDisks = array_keys(config('filesystems.disks', []));

        if ($requestedDisk !== '' && in_array($requestedDisk, $allowedDisks, true)) {
            $this->disk = $requestedDisk;
        }

        try {
            if ($request->has('base_path')) {
                $this->basePath = StorageScope::normalizeRoot((string) $request->input('base_path'));
            } else {
                $requestedDir = StorageScope::normalizeRoot((string) $request->input('directory', ''));

                if ($requestedDir !== '') {
                    $configuredBase = StorageScope::normalizeRoot((string) config('jodit.base_path', 'jodit'));
                    $this->basePath = $this->joinPath($configuredBase, $requestedDir);
                }
            }
        } catch (InvalidArgumentException $exception) {
            return $this->error($exception->getMessage());
        }

        // Per-user directory scoping
        if (config('jodit.user_directory', false) && auth()->check()) {
            $this->basePath = $this->joinPath($this->basePath, 'users/'.auth()->id());
        }

        return null;
    }

    // ---------------------------------------------------------------
    // Actions
    // ---------------------------------------------------------------

    protected function actionFiles(Request $request): JsonResponse
    {
        $path = $this->resolvedPath($request);
        $type = (string) $request->input('type', 'all');
        $search = (string) $request->input('search', '');
        $sortBy = (string) $request->input('sortBy', 'name');
        $order = strtolower((string) $request->input('order', 'asc')) === 'desc' ? 'desc' : 'asc';

        $this->ensureDirectory($path);

        $files = collect(Storage::disk($this->disk)->files($path))
            ->map(function (string $file): array {
                $name = basename($file);
                $isImage = $this->isImage($name);
                $bytes = Storage::disk($this->disk)->size($file);
                $modified = Storage::disk($this->disk)->lastModified($file);

                return [
                    'file'       => $name,
                    'thumb'      => $isImage ? $name : null,
                    'changed'    => date('m/d/Y g:i A', $modified),
                    'changed_ts' => $modified,
                    'size'       => $this->formatBytes($bytes),
                    'size_bytes' => $bytes,
                    'isImage'    => $isImage,
                ];
            })
            ->filter(function (array $item) use ($type): bool {
                if ($type === 'images') {
                    return $item['isImage'];
                }

                if ($type === 'files') {
                    return !$item['isImage'];
                }

                return true;
            })
            ->when($search !== '', fn ($c) => $c->filter(
                fn ($item) => str_contains(mb_strtolower($item['file']), mb_strtolower($search))
            ))
            ->sortBy(function (array $item) use ($sortBy): mixed {
                return match ($sortBy) {
                    'size'    => $item['size_bytes'],
                    'changed' => $item['changed_ts'],
                    default   => mb_strtolower($item['file']),
                };
            }, SORT_REGULAR, $order === 'desc')
            ->map(fn ($item) => array_diff_key($item, array_flip(['size_bytes', 'changed_ts'])))
            ->values()
            ->all();

        return $this->sourceResponse($path, $files, []);
    }

    protected function actionFolders(Request $request): JsonResponse
    {
        $path = $this->resolvedPath($request);
        $this->ensureDirectory($path);

        $folders = collect(Storage::disk($this->disk)->directories($path))
            ->map(fn (string $dir): string => basename($dir))
            ->values()
            ->all();

        if ($path !== trim($this->basePath, '/')) {
            array_unshift($folders, '..');
        }

        return $this->sourceResponse($path, [], $folders);
    }

    protected function actionUpload(Request $request): JsonResponse
    {
        $maxSize = (int) config('jodit.max_file_size', 10240);
        $allowedMimes = config('jodit.allowed_mimes', 'jpeg,jpg,png,gif,webp,avif,pdf,doc,docx,xls,xlsx,zip,txt');

        $request->validate([
            'files'   => 'required',
            'files.*' => "file|max:{$maxSize}|mimes:{$allowedMimes}",
        ]);

        $path = $this->resolvedPath($request);
        $this->ensureDirectory($path);

        $allowedMimeTypes = $this->getAllowedMimeTypes($allowedMimes);
        $uploaded = [];
        $isImages = [];

        foreach ($request->file('files') as $file) {
            // Secondary MIME verification using finfo to prevent extension spoofing
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $detectedMime = $finfo->file($file->getPathname());
            if ($allowedMimeTypes !== [] && !in_array($detectedMime, $allowedMimeTypes, true)) {
                return $this->error('Invalid file type detected.');
            }
            if (config('jodit.preserve_file_names', false)) {
                $ext = $file->getClientOriginalExtension();
                $base = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $name = Str::slug($base).'.'.$ext;
                $counter = 0;
                while (Storage::disk($this->disk)->exists($this->joinPath($path, $name))) {
                    $counter++;
                    $name = Str::slug($base).'-'.$counter.'.'.$ext;
                }
            } else {
                $name = $file->hashName();
            }

            $stored = $file->storeAs($path, $name, $this->disk);

            if ($stored === false) {
                return $this->error('Failed to store the uploaded file.');
            }

            $storedPath = $this->joinPath($path, $name);
            if ($this->isImage($name) && !str_ends_with(strtolower($name), '.svg')) {
                $this->sanitizeImage($storedPath);
            }

            $uploaded[] = Storage::disk($this->disk)->url($storedPath);
            $isImages[] = $this->isImage($name);
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'baseurl'     => '',
                'newfilename' => basename($uploaded[0] ?? ''),
                'files'       => $uploaded,
                'isImages'    => $isImages,
            ],
        ]);
    }

    protected function actionRemove(Request $request): JsonResponse
    {
        $path = $this->resolvedPath($request);
        $name = $this->sanitizeName((string) $request->input('name', ''));

        if (!$name) {
            return $this->error('Name is required.');
        }

        $target = $this->joinPath($path, $name);

        if (Storage::disk($this->disk)->directoryExists($target)) {
            if (!Storage::disk($this->disk)->deleteDirectory($target)) {
                return $this->error('Could not delete the folder.');
            }

            return response()->json(['success' => true, 'data' => []]);
        }

        if (Storage::disk($this->disk)->exists($target)) {
            if (!Storage::disk($this->disk)->delete($target)) {
                return $this->error('Could not delete the file.');
            }

            return response()->json(['success' => true, 'data' => []]);
        }

        return $this->error('File or folder not found.');
    }

    protected function actionRename(Request $request): JsonResponse
    {
        $path = $this->resolvedPath($request);
        $name = $this->sanitizeName((string) $request->input('name', ''));
        $newName = $this->sanitizeName((string) $request->input('newname', ''));

        if (!$name || !$newName) {
            return $this->error('Both name and newname are required.');
        }

        $oldPath = $this->joinPath($path, $name);
        $newPath = $this->joinPath($path, $newName);

        if (!Storage::disk($this->disk)->exists($oldPath) && !Storage::disk($this->disk)->directoryExists($oldPath)) {
            return $this->error('File not found.');
        }

        if (!Storage::disk($this->disk)->move($oldPath, $newPath)) {
            return $this->error('Could not rename the file or folder.');
        }

        return response()->json(['success' => true, 'data' => []]);
    }

    protected function actionCreate(Request $request): JsonResponse
    {
        $path = $this->resolvedPath($request);
        $name = Str::slug($this->sanitizeName((string) $request->input('name', '')));

        if (!$name) {
            return $this->error('Folder name is required.');
        }

        if (!Storage::disk($this->disk)->makeDirectory($this->joinPath($path, $name))) {
            return $this->error('Could not create the folder.');
        }

        return response()->json(['success' => true, 'data' => []]);
    }

    protected function actionMove(Request $request): JsonResponse
    {
        $source = (string) $request->input('from', '');

        if ($source !== '') {
            $source = $this->sanitizeRelativePath($source);
            $name = $this->sanitizeName(basename($source));
            $oldPath = $this->joinPath($this->basePath, $source);
            $newBasePath = $this->joinPath(
                $this->basePath,
                $this->sanitizeRelativePath((string) $request->input('path', '/')),
            );
        } else {
            $path = $this->resolvedPath($request);
            $name = $this->sanitizeName((string) $request->input('name', ''));
            $oldPath = $this->joinPath($path, $name);
            $newBasePath = $this->joinPath(
                $this->basePath,
                $this->sanitizeRelativePath((string) $request->input('newpath', '/')),
            );
        }

        if (!$name) {
            return $this->error('Name is required.');
        }

        $newPath = $this->joinPath($newBasePath, $name);

        if (!Storage::disk($this->disk)->exists($oldPath) && !Storage::disk($this->disk)->directoryExists($oldPath)) {
            return $this->error('File not found.');
        }

        $this->ensureDirectory($newBasePath);

        if (!Storage::disk($this->disk)->move($oldPath, $newPath)) {
            return $this->error('Could not move the file or folder.');
        }

        return response()->json(['success' => true, 'data' => []]);
    }

    protected function actionResize(Request $request): JsonResponse
    {
        $imageManager = $this->imageManager();

        if ($imageManager === null) {
            return $this->error('Install intervention/image and enable GD or Imagick to resize images.');
        }

        $path = $this->resolvedPath($request);
        $name = $this->sanitizeName((string) $request->input('name', ''));
        $width = (int) $request->input('box.w', $request->input('width', 0));
        $height = (int) $request->input('box.h', $request->input('height', 0));

        if (!$name) {
            return $this->error('Name is required.');
        }

        $filePath = $this->joinPath($path, $name);

        if (!Storage::disk($this->disk)->exists($filePath)) {
            return $this->error('File not found.');
        }

        if ($width === 0 && $height === 0) {
            return $this->error('Width or height is required for resize.');
        }

        $targetPath = $this->imageTargetPath($request, $path, $name);

        if ($targetPath === null) {
            return $this->error('New name is invalid.');
        }

        $extension = pathinfo($filePath, PATHINFO_EXTENSION) ?: 'tmp';
        $tempPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'jodit_'.uniqid().'.'.$extension;

        file_put_contents($tempPath, Storage::disk($this->disk)->get($filePath));

        try {
            $image = $imageManager->decodePath($tempPath);
        } catch (\Throwable) {
            unlink($tempPath);

            return $this->error('Could not read image file.');
        }

        if ($width && $height) {
            $image->scale(width: $width, height: $height);
        } elseif ($width) {
            $image->scale(width: $width);
        } else {
            $image->scale(height: $height);
        }

        $image->save($tempPath);
        Storage::disk($this->disk)->put($targetPath, file_get_contents($tempPath));
        unlink($tempPath);

        return response()->json(['success' => true, 'data' => []]);
    }

    protected function actionCrop(Request $request): JsonResponse
    {
        $imageManager = $this->imageManager();

        if ($imageManager === null) {
            return $this->error('Install intervention/image and enable GD or Imagick to crop images.');
        }

        $path = $this->resolvedPath($request);
        $name = $this->sanitizeName((string) $request->input('name', ''));
        $width = (int) $request->input('box.w', $request->input('width', 0));
        $height = (int) $request->input('box.h', $request->input('height', 0));
        $x = (int) $request->input('box.x', $request->input('x', 0));
        $y = (int) $request->input('box.y', $request->input('y', 0));

        if (!$name) {
            return $this->error('Name is required.');
        }

        $filePath = $this->joinPath($path, $name);

        if (!Storage::disk($this->disk)->exists($filePath)) {
            return $this->error('File not found.');
        }

        if ($width <= 0 || $height <= 0) {
            return $this->error('Width and height are required for crop.');
        }

        $targetPath = $this->imageTargetPath($request, $path, $name);

        if ($targetPath === null) {
            return $this->error('New name is invalid.');
        }

        $extension = pathinfo($filePath, PATHINFO_EXTENSION) ?: 'tmp';
        $tempPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'jodit_'.uniqid().'.'.$extension;

        file_put_contents($tempPath, Storage::disk($this->disk)->get($filePath));

        try {
            $image = $imageManager->decodePath($tempPath);
        } catch (\Throwable) {
            unlink($tempPath);

            return $this->error('Could not read image file.');
        }

        $image->crop($width, $height, $x, $y);
        $image->save($tempPath);
        Storage::disk($this->disk)->put($targetPath, file_get_contents($tempPath));
        unlink($tempPath);

        return response()->json(['success' => true, 'data' => []]);
    }

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    /**
     * Resolve the storage path for the current request.
     * Strips directory-traversal sequences from the provided path.
     */
    protected function resolvedPath(Request $request): string
    {
        $relative = $this->sanitizeRelativePath((string) $request->input('path', '/'));

        return $this->joinPath($this->basePath, $relative);
    }

    protected function sanitizeRelativePath(string $path): string
    {
        $path = rawurldecode($path);
        $path = str_replace('\\', '/', $path);

        if (str_contains($path, "\0") || preg_match('/^[a-zA-Z]:\//', ltrim($path, '/'))) {
            throw new InvalidStoragePath('The requested storage path is invalid.');
        }

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                throw new InvalidStoragePath('Parent path traversal is not allowed.');
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    protected function sanitizeName(string $name): string
    {
        $name = rawurldecode($name);

        if (
            $name === ''
            || $name === '.'
            || $name === '..'
            || str_contains($name, "\0")
            || str_contains($name, '/')
            || str_contains($name, '\\')
        ) {
            if ($name === '') {
                return '';
            }

            throw new InvalidStoragePath('The requested file or folder name is invalid.');
        }

        return $name;
    }

    protected function joinPath(string ...$parts): string
    {
        return trim(implode('/', array_filter($parts, fn (string $part): bool => $part !== '')), '/');
    }

    protected function ensureDirectory(string $path): void
    {
        if ($path === '') {
            return;
        }

        if (!Storage::disk($this->disk)->directoryExists($path)) {
            Storage::disk($this->disk)->makeDirectory($path);
        }
    }

    protected function imageTargetPath(Request $request, string $path, string $sourceName): ?string
    {
        $requestedName = trim((string) $request->input('newname', ''));

        if ($requestedName === '') {
            return $this->joinPath($path, $sourceName);
        }

        try {
            $requestedName = $this->sanitizeName($requestedName);
        } catch (InvalidStoragePath) {
            return null;
        }

        $sourceExtension = pathinfo($sourceName, PATHINFO_EXTENSION);

        if ($sourceExtension !== '' && pathinfo($requestedName, PATHINFO_EXTENSION) === '') {
            $requestedName .= '.'.$sourceExtension;
        }

        return $this->joinPath($path, $requestedName);
    }

    protected function imageManager(): ?ImageManagerInterface
    {
        $driver = match (true) {
            extension_loaded('imagick') => ImagickDriver::class,
            extension_loaded('gd') => GdDriver::class,
            default => null,
        };

        return $driver === null ? null : ImageManager::usingDriver($driver);
    }

    /**
     * Build the standard Jodit "sources" response consumed by the file browser.
     */
    protected function sourceResponse(string $storagePath, array $files, array $folders): JsonResponse
    {
        $displayPath = $storagePath === $this->basePath
            ? '/'
            : ltrim(Str::after($storagePath, $this->basePath.'/'), '/');
        $baseUrl = rtrim(Storage::disk($this->disk)->url($this->basePath), '/').'/';

        return response()->json([
            'success' => true,
            'data'    => [
                'sources' => [
                    [
                        'name'    => 'default',
                        'path'    => $displayPath,
                        'baseurl' => $baseUrl,
                        'files'   => $files,
                        'folders' => $folders,
                    ],
                ],
            ],
        ]);
    }

    /**
     * Map a comma-separated list of file extensions to their canonical MIME types.
     *
     * @return array<string>
     */
    protected function getAllowedMimeTypes(string $extensions): array
    {
        $map = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            'bmp'  => 'image/bmp',
            'tif'  => 'image/tiff',
            'tiff' => 'image/tiff',
            'ico'  => 'image/x-icon',
            'svg'  => 'image/svg+xml',
            'pdf'  => 'application/pdf',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls'  => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt'  => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'zip'  => 'application/zip',
            'gz'   => 'application/gzip',
            'rar'  => 'application/x-rar-compressed',
            '7z'   => 'application/x-7z-compressed',
            'txt'  => 'text/plain',
            'csv'  => 'text/csv',
            'json' => 'application/json',
            'xml'  => 'application/xml',
            'mp3'  => 'audio/mpeg',
            'mp4'  => 'video/mp4',
        ];

        $mimeTypes = [];
        foreach (explode(',', $extensions) as $ext) {
            $ext = trim(strtolower($ext));
            if (isset($map[$ext])) {
                $mimeTypes[] = $map[$ext];
            }
        }

        return array_unique($mimeTypes);
    }

    /**
     * Strip EXIF metadata and fix orientation for raster images.
     * Silently skipped when image processing is unavailable.
     */
    protected function sanitizeImage(string $storagePath): void
    {
        $imageManager = $this->imageManager();

        if ($imageManager === null) {
            return;
        }

        $tempPath = null;

        try {
            $extension = pathinfo($storagePath, PATHINFO_EXTENSION) ?: 'tmp';
            $tempPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'jodit_'.uniqid().'.'.$extension;

            file_put_contents($tempPath, Storage::disk($this->disk)->get($storagePath));

            $image = $imageManager->decodePath($tempPath);
            $image->orient();
            $image->save($tempPath);

            Storage::disk($this->disk)->put($storagePath, file_get_contents($tempPath));
        } catch (\Throwable) {
            // Non-fatal — leave the original file intact if sanitization fails.
        } finally {
            if ($tempPath !== null && file_exists($tempPath)) {
                unlink($tempPath);
            }
        }
    }

    protected function isImage(string $filename): bool
    {
        return in_array(
            strtolower(pathinfo($filename, PATHINFO_EXTENSION)),
            ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'svg'],
            true
        );
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes >= 1_048_576) {
            return round($bytes / 1_048_576, 2).' MB';
        }
        if ($bytes >= 1_024) {
            return round($bytes / 1_024, 2).' KB';
        }

        return $bytes.' B';
    }

    protected function error(string $message, int $status = 400): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
