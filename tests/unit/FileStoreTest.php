<?php

namespace TryHackX\HomepageBlocks\Tests\unit;

use Flarum\Foundation\Paths;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TryHackX\HomepageBlocks\Cache\FileStore;
use TryHackX\HomepageBlocks\Cache\StoreUnavailable;

class FileStoreTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/hbstore-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/cache', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($this->root);
    }

    private function store(): FileStore
    {
        return new FileStore(new Paths(['base' => $this->root, 'public' => $this->root, 'storage' => $this->root, 'vendor' => $this->root]));
    }

    private function files(string $pattern): array
    {
        return glob($this->root . '/cache/tryhackx_store/' . $pattern) ?: [];
    }

    #[Test]
    public function a_value_comes_back_with_its_age(): void
    {
        $this->store()->write('a', ['x' => 1]);
        $file = $this->files('*/*.json')[0];
        touch($file, time() - 100);
        clearstatcache();
        $read = $this->store()->read('a');
        $this->assertSame(['x' => 1], $read['value']);
        $this->assertGreaterThanOrEqual(100, $read['age']);
        $this->assertNull($this->store()->read('b'));
    }

    #[Test]
    public function a_held_lock_refuses_the_second_and_is_free_afterwards(): void
    {
        $store = $this->store();
        $inside = $store->withLock('x', fn () => $this->store()->withLock('x', fn () => 'both', false, 'refused'), false);
        $this->assertSame('refused', $inside);
        $this->assertSame('free', $store->withLock('x', fn () => 'free', false, 'refused'));
        $this->assertSame('other', $store->withLock('x', fn () => $this->store()->withLock('y', fn () => 'other', false, 'refused')));
    }

    #[Test]
    public function visitors_share_a_fixed_number_of_lock_files_and_cleaning_never_touches_them(): void
    {
        $store = $this->store();
        for ($i = 0; $i < 1500; $i++) {
            $store->withLock('points:' . sha1("$i"), fn () => null);
        }
        $locks = $this->files('locks/*.lock');
        $this->assertLessThanOrEqual(256, count($locks));
        foreach ($locks as $f) {
            touch($f, time() - 200000);
        }
        for ($i = 0; $i < 256; $i++) {
            $store->clean($this->root . sprintf('/cache/tryhackx_store/%02x', $i));
        }
        $this->assertCount(count($locks), $this->files('locks/*.lock'));
    }

    #[Test]
    public function old_values_go_and_fresh_ones_stay_also_the_ones_an_older_version_left(): void
    {
        $store = $this->store();
        for ($i = 0; $i < 300; $i++) {
            $store->write("k$i", ['i' => $i]);
        }
        $all = $this->files('*/*.json');
        foreach (array_slice($all, 0, 120) as $f) {
            touch($f, time() - 90000);
        }
        file_put_contents($this->root . '/cache/tryhackx_store/' . sha1('old') . '.json', '{}');
        file_put_contents($this->root . '/cache/tryhackx_store/' . sha1('old') . '.json.lock', '');
        foreach ($this->files('*.json*') as $f) {
            touch($f, time() - 90000);
        }
        clearstatcache();
        $store->clean($this->root . '/cache/tryhackx_store');
        for ($i = 0; $i < 256; $i++) {
            $store->clean($this->root . sprintf('/cache/tryhackx_store/%02x', $i));
        }
        $this->assertCount(180, $this->files('*/*.json'));
        $this->assertCount(0, $this->files('*.json*'));
    }

    #[Test]
    public function a_folder_that_cannot_be_written_is_said_aloud(): void
    {
        file_put_contents($this->root . '/cache/tryhackx_store', 'a file where the folder should be');
        $store = $this->store();
        $this->assertFalse($store->usable());
        $this->assertSame('ran', $store->withLock('x', fn () => 'ran', false));
        $this->expectException(StoreUnavailable::class);
        $store->withLock('x', fn () => 'ran');
    }
}
