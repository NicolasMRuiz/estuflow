<?php

namespace Tests\Feature;

use App\Account\ProfilePhotos;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_photo_endpoints_require_verified_own_session(): void
    {
        foreach (['profile.photo.store', 'profile.photo.destroy'] as $route) {
            $this->post(route($route))->assertRedirect(route('login'));
        }
        $this->get(route('profile.photo.show'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create());
        $this->post(route('profile.photo.store'), ['photo' => UploadedFile::fake()->image('photo.jpg')])->assertRedirect(route('verification.notice'));
        $this->post(route('profile.photo.destroy'))->assertRedirect(route('verification.notice'));
        $this->get(route('profile.photo.show'))->assertRedirect(route('verification.notice'));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** @return list<array{string}> */
    public static function imageFormats(): array
    {
        return [['jpg'], ['png'], ['webp']];
    }

    #[DataProvider('imageFormats')]
    public function test_real_allowed_images_are_reencoded_to_small_private_jpeg(string $format): void
    {
        $user = User::factory()->create();
        $photo = UploadedFile::fake()->image('nombre-publico.'.$format, 600, 300);
        $this->actingAs($user)->post(route('profile.photo.store'), ['photo' => $photo])->assertRedirect(route('profile.index'))->assertSessionHasNoErrors();
        $path = $user->fresh()->profile_photo_path;
        $this->assertMatchesRegularExpression('/^profile-photos\/[0-9a-f-]{36}\.jpg$/', $path);
        Storage::disk('local')->assertExists($path);
        $bytes = Storage::disk('local')->get($path);
        $dimensions = getimagesizefromstring($bytes);
        $this->assertSame([256, 256, IMAGETYPE_JPEG], array_slice($dimensions, 0, 3));
        $this->assertStringNotContainsString('nombre-publico', $path);
        $this->assertArrayNotHasKey('profile_photo_path', $user->fresh()->toArray());
        $this->get(route('profile.index'))->assertOk()->assertSee(route('profile.photo.show'), escape: false)->assertSee('Quitar foto')->assertDontSee('profile-heading');
        $response = $this->get(route('profile.photo.show'))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($bytes, $response->getContent());
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_only_current_photo_can_be_served_replaced_or_removed(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $photos = app(ProfilePhotos::class);
        $photos->replace($other, UploadedFile::fake()->image('other.png'));
        $otherPath = $other->profile_photo_path;
        $this->actingAs($user)->get(route('profile.photo.show', ['user_id' => $other->id]))->assertNotFound();
        $this->post(route('profile.photo.store'), ['photo' => UploadedFile::fake()->image('photo.png'), 'user_id' => $other->id])->assertSessionHasErrors('photo');
        $this->assertNull($user->fresh()->profile_photo_path);
        Storage::disk('local')->assertExists($otherPath);

        $this->post(route('profile.photo.store'), ['photo' => UploadedFile::fake()->image('first.png')])->assertSessionHasNoErrors();
        $first = $user->fresh()->profile_photo_path;
        $this->post(route('profile.photo.store'), ['photo' => UploadedFile::fake()->image('second.png')])->assertSessionHasNoErrors();
        $second = $user->fresh()->profile_photo_path;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);
        $this->post(route('profile.photo.destroy'))->assertRedirect(route('profile.index'));
        $this->assertNull($user->fresh()->profile_photo_path);
        Storage::disk('local')->assertMissing($second);
        Storage::disk('local')->assertExists($otherPath);
        $this->get(route('profile.photo.show'))->assertNotFound();
        $this->post(route('profile.photo.destroy'))->assertRedirect(route('profile.index'));
        $this->assertSame($otherPath, $other->fresh()->profile_photo_path);
    }

    public function test_reencoding_discards_source_metadata_and_appended_payload(): void
    {
        $original = UploadedFile::fake()->image('source.jpg', 40, 30)->get();
        $metadata = "Exif\0\0private-location-fixture";
        $image = "\xff\xd8\xff\xe1".pack('n', strlen($metadata) + 2).$metadata.substr($original, 2).'<script>fixture-payload</script>';
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('profile.photo.store'), ['photo' => UploadedFile::fake()->createWithContent('source.jpg', $image)])->assertSessionHasNoErrors();
        $bytes = Storage::disk('local')->get($user->fresh()->profile_photo_path);
        $this->assertStringNotContainsString('private-location-fixture', $bytes);
        $this->assertStringNotContainsString('fixture-payload', $bytes);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($bytes)[2]);
    }

    public function test_phone_jpeg_orientation_is_applied_before_crop_and_metadata_is_removed(): void
    {
        $source = imagecreatetruecolor(40, 20);
        imagefilledrectangle($source, 0, 0, 19, 19, 0xFF0000);
        imagefilledrectangle($source, 20, 0, 39, 19, 0x0000FF);
        ob_start();
        imagejpeg($source, null, 100);
        $jpeg = ob_get_clean();
        imagedestroy($source);
        // Minimal valid EXIF IFD0 fixture: orientation 6 means rotate 90° clockwise.
        $exif = "Exif\0\0MM\x00\x2a\x00\x00\x00\x08\x00\x01".pack('nnNnnN', 0x0112, 3, 1, 6, 0, 0);
        $jpeg = "\xff\xd8\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('profile.photo.store'), ['photo' => UploadedFile::fake()->createWithContent('phone.jpg', $jpeg)])->assertSessionHasNoErrors();
        $bytes = Storage::disk('local')->get($user->fresh()->profile_photo_path);
        $image = imagecreatefromstring($bytes);
        $top = imagecolorsforindex($image, imagecolorat($image, 128, 20));
        $bottom = imagecolorsforindex($image, imagecolorat($image, 128, 235));
        $this->assertGreaterThan(220, $top['red']);
        $this->assertLessThan(30, $top['blue']);
        $this->assertGreaterThan(220, $bottom['blue']);
        $this->assertLessThan(30, $bottom['red']);
        $this->assertStringNotContainsString('Exif', $bytes);
        imagedestroy($image);
    }

    public function test_invalid_oversized_deceptive_or_executable_files_do_not_replace_existing_photo(): void
    {
        $user = User::factory()->create();
        app(ProfilePhotos::class)->replace($user, UploadedFile::fake()->image('valid.png'));
        $path = $user->profile_photo_path;
        $invalid = [
            UploadedFile::fake()->createWithContent('fake.png', '%PDF-1.7 unrelated document'),
            UploadedFile::fake()->createWithContent('image.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->image('animated.gif'),
            UploadedFile::fake()->image('huge.jpg', 5000, 10),
            UploadedFile::fake()->image('too-many-pixels.png', 3500, 3500),
            UploadedFile::fake()->image('large.jpg')->size(2049),
        ];
        foreach ($invalid as $file) {
            $this->actingAs($user)->post(route('profile.photo.store'), ['photo' => $file])->assertRedirect(route('profile.index').'#foto-de-perfil')->assertSessionHasErrors('photo');
            $this->assertSame($path, $user->fresh()->profile_photo_path);
            $this->assertSame([$path], Storage::disk('local')->allFiles());
        }
        $this->post(route('profile.photo.store'), ['photo' => ['invalid']])->assertSessionHasErrors('photo');
        $this->post(route('profile.photo.store'))->assertSessionHasErrors('photo');
    }

    public function test_database_failure_removes_new_file_and_keeps_previous_photo(): void
    {
        $user = User::factory()->create();
        $photos = app(ProfilePhotos::class);
        $photos->replace($user, UploadedFile::fake()->image('first.png'));
        $path = $user->profile_photo_path;
        User::saving(function (User $saving): void {
            if ($saving->isDirty('profile_photo_path')) {
                throw new RuntimeException('Simulated persistence failure');
            }
        });
        try {
            $photos->replace($user, UploadedFile::fake()->image('second.png'));
            $this->fail('The simulated database failure must be propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated persistence failure', $exception->getMessage());
        }
        $this->assertSame($path, $user->fresh()->profile_photo_path);
        $this->assertSame([$path], Storage::disk('local')->allFiles());
        try {
            $photos->remove($user);
            $this->fail('The simulated removal failure must be propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated persistence failure', $exception->getMessage());
        }
        $this->assertSame($path, $user->fresh()->profile_photo_path);
        Storage::disk('local')->assertExists($path);
    }

    public function test_photo_upload_is_throttled_without_changing_the_limit_of_other_accounts(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->post(route('profile.photo.store'))->assertSessionHasErrors('photo');
        }
        $this->post(route('profile.photo.store'))->assertSessionHasErrors('auth');
        $this->assertNull($user->fresh()->profile_photo_path);
        $this->actingAs(User::factory()->create())->post(route('profile.photo.store'), ['photo' => UploadedFile::fake()->image('photo.jpg')])->assertSessionHasNoErrors();
    }
}
