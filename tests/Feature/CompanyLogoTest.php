<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CompanyLogoTest extends TestCase
{
    use RefreshDatabase;

    private array $made = [];

    protected function tearDown(): void
    {
        foreach ($this->made as $path) {
            File::delete(public_path($path));
        }
        parent::tearDown();
    }

    private function form(Company $c, array $extra = []): array
    {
        return ['name' => $c->name, 'code' => $c->code, 'color' => $c->color, 'is_active' => 1, 'in_group_total' => 1] + $extra;
    }

    #[Test]
    public function a_company_without_a_logo_shows_its_initials_and_one_with_a_logo_shows_the_image(): void
    {
        $w = $this->world();
        $html = $this->actingAs($w['userA'])->get('/dashboard')->assertOk()->getContent();
        $this->assertStringNotContainsString('logo"', $html);

        $w['a']->update(['logo_path' => 'images/logos/HAUTO.png']);
        $this->actingAs($w['userA']->fresh())->get('/dashboard')
            ->assertSee(asset('images/logos/HAUTO.png'), false)
            ->assertSee('alt="'.e($w['a']->name).' logo"', false);
    }

    #[Test]
    public function an_admin_can_upload_replace_and_remove_a_logo(): void
    {
        $w = $this->world();
        $a = $w['a'];

        $this->actingAs($w['admin'])->put(route('admin.companies.update', $a), $this->form($a, [
            'logo' => UploadedFile::fake()->image('logo.png', 300, 150),
        ]))->assertRedirect(route('admin.companies.index'));
        $first = $a->fresh()->logo_path;
        $this->made[] = $first;
        $this->assertStringStartsWith(Company::LOGO_UPLOAD_DIR.'/', $first);
        $this->assertFileExists(public_path($first));

        $this->put(route('admin.companies.update', $a), $this->form($a, [
            'logo' => UploadedFile::fake()->image('new.jpg', 300, 150),
        ]));
        $second = $a->fresh()->logo_path;
        $this->made[] = $second;
        $this->assertNotSame($first, $second);
        $this->assertFileDoesNotExist(public_path($first), 'replaced upload is deleted');

        $this->put(route('admin.companies.update', $a), $this->form($a, ['remove_logo' => 1]));
        $this->assertNull($a->fresh()->logo_path);
        $this->assertFileDoesNotExist(public_path($second));
    }

    #[Test]
    public function svg_and_non_image_logos_are_rejected_and_the_ceo_cannot_upload(): void
    {
        $w = $this->world();
        $a = $w['a'];
        $svg = UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->actingAs($w['admin'])->put(route('admin.companies.update', $a), $this->form($a, ['logo' => $svg]))
            ->assertSessionHasErrors('logo');
        $this->put(route('admin.companies.update', $a), $this->form($a, ['logo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]))
            ->assertSessionHasErrors('logo');
        $this->assertNull($a->fresh()->logo_path);

        $this->actingAs($w['ceo'])->put(route('admin.companies.update', $a), $this->form($a, [
            'logo' => UploadedFile::fake()->image('logo.png', 300, 150),
        ]))->assertForbidden();
        $this->assertNull($a->fresh()->logo_path);
    }

    #[Test]
    public function company_pages_use_the_company_colour_and_group_pages_keep_the_default(): void
    {
        $w = $this->world();
        $w['a']->update(['color' => '#9F7AEA']);
        $w['b']->update(['color' => '#ED8936']);

        $this->actingAs($w['userA']->fresh())->get('/dashboard')->assertSee('style="--accent: #9F7AEA"', false);
        $this->actingAs($w['admin'])->get(route('group.companies.dashboard', $w['b']))->assertSee('style="--accent: #ED8936"', false);
        $this->actingAs($w['admin'])->get('/group')->assertOk()->assertDontSee('--accent:', false);
    }
}
