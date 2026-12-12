<?php
declare(strict_types=1);

namespace App\Catalog;

use App\Http\HttpException;
use PDO;

/**
 * Photos des menus envoyées par l'équipe.
 *
 * Sécurité : le type est détecté à partir du contenu du fichier (jamais de l'extension ni du type annoncé
 * par le navigateur), seules les images JPEG, PNG et WebP sont acceptées, le nom du fichier est tiré au sort
 * et le dossier de destination n'exécute aucun script (voir public/uploads/.htaccess).
 */
final class ImageStorage
{
    public const MAX_BYTES = 3 * 1024 * 1024;
    public const MAX_DIMENSION = 6000;
    public const URL_PREFIX = '/uploads/menus/';
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(private readonly string $directory)
    {
    }

    public static function default(): self
    {
        return new self(dirname(__DIR__, 2) . '/public/uploads/menus');
    }

    /**
     * Enregistre une image envoyée par formulaire ($_FILES['image']) et renvoie son adresse publique.
     *
     * @param mixed $file entrée de $_FILES
     * @throws HttpException 422 si le fichier est absent, trop lourd ou n'est pas une image acceptée
     */
    public function store(mixed $file): string
    {
        if (!is_array($file) || !is_int($file['error'] ?? null) || is_array($file['tmp_name'] ?? null)) {
            throw new HttpException('Choisissez une image à envoyer.', 422);
        }
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new HttpException(self::tooLargeMessage(), 422);
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new HttpException('L\'image n\'a pas pu être reçue. Merci de réessayer.', 422);
        }

        $extension = $this->validate($file['tmp_name'], (int) $file['size']);
        $name = bin2hex(random_bytes(16)) . '.' . $extension;

        if (!is_dir($this->directory) && !mkdir($this->directory, 0755, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Dossier des images inaccessible : ' . $this->directory);
        }
        if (!move_uploaded_file($file['tmp_name'], $this->directory . '/' . $name)) {
            throw new \RuntimeException('Impossible d\'enregistrer l\'image envoyée.');
        }
        chmod($this->directory . '/' . $name, 0644);

        return self::URL_PREFIX . $name;
    }

    /**
     * Vérifie le contenu d'un fichier et renvoie l'extension à utiliser.
     *
     * @throws HttpException 422
     */
    public function validate(string $path, int $size): string
    {
        if ($size > self::MAX_BYTES) {
            throw new HttpException(self::tooLargeMessage(), 422);
        }

        $type = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $dimensions = @getimagesize($path);
        if (!isset(self::TYPES[$type]) || $dimensions === false || $dimensions['mime'] !== $type) {
            throw new HttpException('Seules les images JPEG, PNG ou WebP sont acceptées.', 422);
        }
        if ($dimensions[0] > self::MAX_DIMENSION || $dimensions[1] > self::MAX_DIMENSION) {
            throw new HttpException(sprintf('L\'image ne doit pas dépasser %d pixels de côté.', self::MAX_DIMENSION), 422);
        }

        return self::TYPES[$type];
    }

    /** Adresse d'une image envoyée par l'équipe (et non d'une image externe de démonstration). */
    public static function isUploadedUrl(string $url): bool
    {
        return preg_match('#^' . preg_quote(self::URL_PREFIX, '#') . '[a-f0-9]{32}\.(jpg|png|webp)$#', $url) === 1;
    }

    /**
     * Supprime les fichiers envoyés qui ne sont plus utilisés par aucun menu.
     *
     * @param list<string> $urls adresses retirées d'un menu
     */
    public function deleteUnused(PDO $pdo, array $urls): void
    {
        $check = $pdo->prepare('SELECT 1 FROM menu_images WHERE url = :url LIMIT 1');
        foreach (array_unique($urls) as $url) {
            if (!self::isUploadedUrl($url)) {
                continue;
            }
            $check->execute(['url' => $url]);
            $path = $this->directory . '/' . basename($url);
            if ($check->fetchColumn() === false && is_file($path)) {
                unlink($path);
            }
        }
    }

    private static function tooLargeMessage(): string
    {
        return sprintf('L\'image ne doit pas dépasser %d Mo.', self::MAX_BYTES / 1024 / 1024);
    }
}
