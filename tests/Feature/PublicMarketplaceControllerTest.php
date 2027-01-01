<?php

namespace Tests\Feature;

use App\Models\ServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicMarketplaceControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_catalog_can_show_approved_unclaimed_business_profiles_without_private_contacts(): void
    {
        ServiceProvider::create([
            'identity_hash' => hash('sha256', 'gbizinfo-catalog-candidate'),
            'business_name' => 'Chugoku Test Business',
            'corporate_number' => '1234567890123',
            'category_id' => 10,
            'prefecture_code' => '32',
            'city' => 'Izumo',
            'source_name' => 'gbizinfo',
            'source_ref_id' => '1234567890123',
            'source_license_code' => 'gbizinfo_api_or_download_terms',
            'source_terms_url' => 'https://example.test/terms',
            'source_record_url' => 'https://example.test/record',
            'source_collected_at' => now(),
            'public_listing_approved_at' => now(),
            'catalog_status' => 'published',
            'claim_status' => 'unclaimed',
            'verification_level' => 'scraped_only',
            'status' => 'active',
        ]);

        $this->getJson('/api/catalog?prefecture=32&city=Izumo')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.data.0.business_name', 'Chugoku Test Business')
            ->assertJsonPath('data.data.0.claim_label', 'Perfil não reivindicado')
            ->assertJsonPath('data.data.0.verification_label', 'Ainda não verificado')
            ->assertDontSee('contact_phone')
            ->assertDontSee('contact_email');
    }

    public function test_service_request_is_saved_and_history_is_session_isolated(): void
    {
        $sessionId = (string) Str::uuid();

        $this->postJson('/api/service-requests', [
            'session_id' => $sessionId,
            'client_name' => 'Cliente de Teste',
            'client_contact' => '09000000000',
            'city' => 'Izumo, Shimane',
            'service_title' => 'Limpeza',
            'service_details' => 'Preciso de limpeza residencial.',
            'privacy_consent' => true,
        ])->assertCreated()
          ->assertJsonPath('status', 1);

        $this->getJson('/api/service-requests?session_id=' . $sessionId)
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.client.name', 'Cliente de Teste')
            ->assertDontSee('09000000000');

        $this->getJson('/api/service-requests?session_id=' . (string) Str::uuid())
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_service_request_requires_explicit_privacy_consent(): void
    {
        $this->postJson('/api/service-requests', [
            'session_id' => (string) Str::uuid(),
            'client_name' => 'Cliente de Teste',
            'client_contact' => '09000000000',
            'city' => 'Izumo',
            'service_title' => 'Limpeza',
            'service_details' => 'Preciso de limpeza residencial.',
            'privacy_consent' => false,
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['privacy_consent']);
    }

    public function test_provider_signup_stays_private_pending_manual_verification(): void
    {
        $response = $this->postJson('/api/provider-signups', [
            'name' => 'Prestador de Teste',
            'category' => 'TI',
            'city' => 'Izumo, Shimane',
            'contact' => '09000000000',
            'description' => 'Suporte técnico residencial.',
            'privacy_consent' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', 1);

        $this->assertDatabaseHas('maisu_provider_signups', [
            'name' => 'Prestador de Teste',
            'status' => 'pending_verification',
        ]);

        $this->getJson('/api/professionals')
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_public_directory_only_returns_claimed_identity_verified_profiles(): void
    {
        ServiceProvider::create([
            'identity_hash' => hash('sha256', 'verified-provider'),
            'name' => 'Prestador Verificado',
            'business_name' => 'Empresa Verificada',
            'prefecture_code' => '32',
            'city' => 'Izumo',
            'source_name' => 'manual_review',
            'claim_status' => 'claimed',
            'verification_level' => 'verified_identity',
            'status' => 'active',
            'quality_score' => 90,
            'rating_avg' => 4.8,
            'reviews_count' => 3,
        ]);

        ServiceProvider::create([
            'identity_hash' => hash('sha256', 'unverified-provider'),
            'name' => 'Prestador Não Verificado',
            'prefecture_code' => '32',
            'city' => 'Izumo',
            'source_name' => 'legacy_import',
            'claim_status' => 'unclaimed',
            'verification_level' => 'scraped_only',
            'status' => 'active',
            'quality_score' => 50,
        ]);

        $this->getJson('/api/professionals?city=Izumo')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.name', 'Empresa Verificada')
            ->assertDontSee('contact_phone')
            ->assertDontSee('contact_email');
    }

    public function test_phrasebook_translates_only_known_phrases(): void
    {
        $this->postJson('/api/ai/translate', ['text' => 'Bom dia'])
            ->assertOk()
            ->assertJsonPath('translated_text', 'おはようございます。');

        $this->postJson('/api/ai/translate', ['text' => 'Texto que não existe no glossário'])
            ->assertStatus(503)
            ->assertJsonPath('status', 0);
    }

    public function test_firebase_web_config_is_not_available_without_environment_configuration(): void
    {
        config([
            'services.firebase.web.apiKey' => null,
            'services.firebase.web.projectId' => null,
        ]);

        $this->getJson('/api/firebase-web-config')
            ->assertStatus(503)
            ->assertJsonPath('status', 0)
            ->assertDontSee('private_key');
    }

    public function test_health_response_does_not_expose_runtime_details(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('mode', 'production')
            ->assertDontSee('php_version')
            ->assertDontSee('database_host');
    }
}
