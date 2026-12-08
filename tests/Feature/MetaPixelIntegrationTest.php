<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\BoliviaEcosystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MetaPixelIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_pixel_renders_on_public_and_commercial_funnel_routes(): void
    {
        $this->seed(BoliviaEcosystemSeeder::class);
        $dropshipper = User::where('email', 'dropshipper@bolidrop.bo')->firstOrFail();

        // 1. Portada pública (incluye evento Lead)
        $this->get('/')
            ->assertOk()
            ->assertSee("fbq('init', '1125103290243049')", false)
            ->assertSee("fbq('track', 'PageView')", false)
            ->assertSee('https://www.facebook.com/tr?id=1125103290243049&ev=PageView&noscript=1', false)
            ->assertSee("bolidropTrackMeta?.('Lead'", false);

        // 2. Login y Registro (incluye CompleteRegistration)
        $this->get('/login')
            ->assertOk()
            ->assertSee("fbq('init', '1125103290243049')", false);

        $this->get('/registro')
            ->assertOk()
            ->assertSee("fbq('init', '1125103290243049')", false)
            ->assertSee("bolidropTrackMeta?.('CompleteRegistration'", false);

        // 3. Catálogo (incluye ViewContent en modal)
        $this->actingAs($dropshipper)->get('/catalogo')
            ->assertOk()
            ->assertSee("fbq('init', '1125103290243049')", false)
            ->assertSee("bolidropTrackMeta?.('ViewContent'", false);

        // 4. Checkout (incluye InitiateCheckout y Purchase)
        $this->actingAs($dropshipper)->get('/checkout-demo')
            ->assertOk()
            ->assertSee("fbq('init', '1125103290243049')", false)
            ->assertSee("bolidropTrackMeta?.('InitiateCheckout'", false)
            ->assertSee("bolidropTrackMeta?.('Purchase'", false);

        // 5. Tracking autenticado
        $this->actingAs($dropshipper)->get('/tracking')
            ->assertOk()
            ->assertSee("fbq('init', '1125103290243049')", false);
    }

    public function test_meta_pixel_is_excluded_from_internal_operational_and_fintech_panels(): void
    {
        $this->seed(BoliviaEcosystemSeeder::class);
        $admin       = User::where('email', 'admin@bolidrop.bo')->firstOrFail();
        $provider    = User::where('email', 'proveedor@bolidrop.bo')->firstOrFail();
        $dropshipper = User::where('email', 'dropshipper@bolidrop.bo')->firstOrFail();
        $carrier     = User::where('email', 'carrier@bolidrop.bo')->firstOrFail();

        $this->actingAs($admin)->get('/panel/admin')
            ->assertOk()
            ->assertDontSee('1125103290243049')
            ->assertDontSee('connect.facebook.net');

        $this->actingAs($admin)->get('/admin/recargas')
            ->assertOk()
            ->assertDontSee('1125103290243049');

        $this->actingAs($admin)->get('/settlements')
            ->assertOk()
            ->assertDontSee('1125103290243049');

        $this->actingAs($provider)->get('/panel/proveedor')
            ->assertOk()
            ->assertDontSee('1125103290243049');

        $this->actingAs($carrier)->get('/panel/carrier')
            ->assertOk()
            ->assertDontSee('1125103290243049');

        $this->actingAs($dropshipper)->get('/panel/dropshipper')
            ->assertOk()
            ->assertDontSee('1125103290243049');
    }

    public function test_invalid_or_empty_pixel_id_is_never_rendered(): void
    {
        config(['services.meta.pixel_id' => '12345<script>alert(1)</script>']);
        $this->get('/')
            ->assertOk()
            ->assertDontSee('connect.facebook.net')
            ->assertDontSee('<script>alert(1)</script>', false);

        config(['services.meta.pixel_id' => '']);
        $this->get('/')
            ->assertOk()
            ->assertDontSee('connect.facebook.net');
    }
}
