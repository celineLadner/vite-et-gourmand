<?php
declare(strict_types=1);

namespace Tests\Integration\Catalog;

use App\Catalog\ImageStorage;
use App\Http\HttpException;
use Tests\Integration\DatabaseTestCase;

final class ImageStorageTest extends DatabaseTestCase
{
    /** Image PNG de 1 × 1 pixel. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/vg-images-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
        parent::tearDown();
    }

    private function file(string $content): string
    {
        $path = $this->directory . '/upload.tmp';
        file_put_contents($path, $content);
        return $path;
    }

    public function testRealImageIsAcceptedWhateverItsName(): void
    {
        $path = $this->file(base64_decode(self::PNG));

        self::assertSame('png', (new ImageStorage($this->directory))->validate($path, filesize($path)));
    }

    public function testScriptDisguisedAsAnImageIsRefused(): void
    {
        $path = $this->file("GIF89a<?php system(\$_GET['c']); ?>");

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('JPEG, PNG ou WebP');
        (new ImageStorage($this->directory))->validate($path, filesize($path));
    }

    public function testTooLargeFileIsRefused(): void
    {
        $path = $this->file(base64_decode(self::PNG));

        $this->expectExceptionMessage('3 Mo');
        (new ImageStorage($this->directory))->validate($path, ImageStorage::MAX_BYTES + 1);
    }

    public function testOnlyGeneratedNamesAreConsideredUploads(): void
    {
        self::assertTrue(ImageStorage::isUploadedUrl('/uploads/menus/' . str_repeat('a1', 16) . '.webp'));
        self::assertFalse(ImageStorage::isUploadedUrl('/uploads/menus/../../index.php'));
        self::assertFalse(ImageStorage::isUploadedUrl('https://images.unsplash.com/photo.jpg'));
    }

    public function testUnusedUploadsAreDeletedButStillUsedOnesAreKept(): void
    {
        $unused = str_repeat('b2', 16) . '.png';
        $used = str_repeat('c3', 16) . '.png';
        touch("$this->directory/$unused");
        touch("$this->directory/$used");
        $this->pdo->exec("INSERT INTO menu_images (menu_id, url, alt, position) VALUES (1, '/uploads/menus/$used', 'Photo utilisée', 9)");

        (new ImageStorage($this->directory))->deleteUnused($this->pdo, ["/uploads/menus/$unused", "/uploads/menus/$used"]);

        self::assertFileDoesNotExist("$this->directory/$unused");
        self::assertFileExists("$this->directory/$used");
    }
}
