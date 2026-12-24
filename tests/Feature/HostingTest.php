<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Uploads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * What the online server needs: images in a bucket, email over HTTPS and a safe first start
 */
class HostingTest extends TestCase
{
    use RefreshDatabase;

    public function test_images_are_stored_served_and_deleted_through_the_uploads_disk(): void
    {
        Storage::fake('uploads', ['throw' => true]);
        $path = app(Uploads::class)->store(UploadedFile::fake()->image('a.jpg', 2000, 1000), 'products', 'product_1_a.jpg', 1200);

        $this->assertSame('uploads/products/product_1_a.jpg', $path);
        $response = $this->get('/' . $path)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(1200, getimagesizefromstring($response->getContent())[0]);
        $this->assertStringContainsString('immutable', $response->headers->get('Cache-Control'));
        $this->assertEmpty($response->headers->getCookies());

        app(Uploads::class)->delete('https://example.com/uploads/products/product_1_a.jpg');
        Storage::disk('uploads')->assertExists('products/product_1_a.jpg');
        app(Uploads::class)->delete($path);
        $this->get('/' . $path)->assertNotFound();
    }

    public function test_a_webp_photo_with_a_wrong_name_can_be_uploaded_and_shown(): void
    {
        Storage::fake('uploads', ['throw' => true]);
        $file = tempnam(sys_get_temp_dir(), 'webp');
        imagewebp(imagecreatetruecolor(2000, 1000), $file);
        $this->actingAs(User::create(['name' => 'Sari', 'email' => 'sari@example.com', 'password' => 'secret-password', 'role' => 'ekspor', 'phone' => '0811', 'country' => 'Indonesia']));

        $this->postJson(route('product.store'), [
            'product_name' => 'Kopi', 'product_description' => 'Enak', 'category' => 'Food & Beverages', 'price' => 10, 'stock_quantity' => 5,
            'weight' => 1, 'country_of_origin' => 'Indonesia', 'product_image' => new UploadedFile($file, 'photo.jpg', null, null, true),
        ])->assertOk();
        @unlink($file);

        $image = \App\Models\Product::sole()->product_image;
        $this->assertStringEndsWith('.webp', $image);
        $response = $this->get('/' . $image)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertSame(1200, getimagesizefromstring($response->getContent())[0]);
    }

    public function test_a_large_portrait_photo_of_a_phone_is_turned_upright_with_little_memory(): void
    {
        // A JPEG with the EXIF tag "turn right" that phones write for portrait photos
        $file = tempnam(sys_get_temp_dir(), 'jpg');
        imagejpeg(imagecreatetruecolor(4000, 3000), $file, 60);
        $exif = "Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
        file_put_contents($file, substr_replace(file_get_contents($file), "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif, 2, 0));

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $this->assertTrue((new \App\Services\ImageOptimizer())->optimize($file, 1200)['optimized']);
        $this->assertLessThan(80 * 1024 * 1024, memory_get_peak_usage() - $before);
        $this->assertSame([900, 1200], array_slice(getimagesize($file), 0, 2));
        @unlink($file);
    }

    public function test_only_images_can_be_requested(): void
    {
        foreach (['uploads/products/x.php', 'uploads/other/x.jpg', 'uploads/products/..%2F..%2F.env', 'uploads/products/missing.jpg'] as $path) {
            $this->get('/' . $path)->assertNotFound();
        }
    }

    public function test_a_new_profile_picture_replaces_the_old_one(): void
    {
        Storage::fake('uploads', ['throw' => true]);
        $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com', 'password' => 'secret-password', 'role' => 'impor', 'phone' => '0811', 'country' => 'Indonesia']);
        $this->actingAs($user, 'sanctum');

        foreach (['a.png', 'b.png'] as $name) {
            $this->postJson('/api/profile/picture', ['profile_picture' => UploadedFile::fake()->image($name, 50, 50)])->assertOk();
        }

        $this->assertCount(1, Storage::disk('uploads')->allFiles('profiles'));
        $this->get('/' . $user->fresh()->profile_picture)->assertOk();
    }

    public function test_email_can_be_sent_over_https_with_brevo(): void
    {
        config(['mail.default' => 'brevo', 'services.brevo.key' => 'test-key']);

        $this->assertStringStartsWith('brevo+api://', (string) Mail::mailer('brevo')->getSymfonyTransport());
    }

    public function test_the_first_setup_creates_one_admin_and_only_with_a_long_password(): void
    {
        config(['deploy.admin_email' => 'boss@example.com', 'deploy.admin_password' => 'short']);
        $this->artisan('app:first-setup')->assertSuccessful();
        $this->assertDatabaseCount('users', 0);

        config(['deploy.admin_password' => 'a-long-test-password']);
        $this->artisan('app:first-setup')->assertSuccessful();
        $this->artisan('app:first-setup')->assertSuccessful();

        $admin = User::sole();
        $this->assertSame('admin', $admin->role);
        $this->assertTrue(Hash::check('a-long-test-password', $admin->password));
    }

    public function test_nobody_can_sign_in_to_the_example_accounts_with_the_public_passwords(): void
    {
        config(['deploy.demo_data' => true]);
        $this->artisan('app:first-setup')->assertSuccessful();

        $this->assertGreaterThan(5, User::count());
        $this->assertDatabaseHas('products', ['status' => 'approved']);
        preg_match_all("/Hash::make\('([^']+)'\)/", file_get_contents(database_path('seeders/UserSeeder.php')), $public);
        $this->assertNotEmpty($public[1]);
        $this->assertSame(1, User::distinct()->count('password'));
        foreach (array_unique($public[1]) as $password) {
            $this->assertFalse(Hash::check($password, User::first()->password));
        }
    }
}
