<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $root = sys_get_temp_dir().'/powergym-test-'.getmypid();
        $storageFakeRoot = $root.'/fakes';
        Config::set('excel.temporary_files.local_path', $root.'/excel');
        Config::set('filesystems.disks.local.root', $root.'/local');
        Config::set('filesystems.disks.membership_payment_proofs.root', $root.'/membership');
        Config::set('filesystems.disks.sales_payment_proofs.root', $root.'/sales');
        Config::set('filesystems.disks.visit_payment_proofs.root', $root.'/visits');
        Config::set('filesystems.testing.disk', $storageFakeRoot);
    }

    protected function fakeStorage(string $disk): void
    {
        $root = sys_get_temp_dir().'/powergym-fake-'.$disk.'-'.bin2hex(random_bytes(6));
        Storage::set($disk, Storage::build(['driver' => 'local', 'root' => $root, 'throw' => true]));
    }
}
