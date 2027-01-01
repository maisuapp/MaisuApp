<?php

namespace App\Http\Controllers;

use App\Models\MaisuProviderSignup;
use App\Models\MaisuServiceRequest;
use App\Models\ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PublicMarketplaceController extends Controller
{
    public function __construct()
    {
        $this->middleware('throttle:60,1')->only(['professionals']);
        $this->middleware('throttle:5,1')->only(['storeRequest', 'storeProviderSignup']);
        $this->middleware('throttle:30,1')->only(['requestHistory', 'translatePhrase']);
    }

    public function health()
    {
        $databaseConnected = false;
        try {
            DB::connection()->getPdo();
            $databaseConnected = true;
        } catch (Throwable $e) {
            // Do not expose connection details in a public health response.
        }

        return response()->json([
            'status' => 'ok',
            'mode' => 'production',
            'database_connected' => $databaseConnected,
        ]);
    }

    public function firebaseWebConfig()
    {
        $config = config('services.firebase.web', []);
        if (empty($config['apiKey']) || empty($config['projectId'])) {
            return response()->json([
                'status' => 0,
                'message' => 'Firebase Web Messaging is not configured.',
            ], 503);
        }

        return response()->json($config);
    }

    /**
     * Public discovery catalog. Only records explicitly approved for publication are exposed.
     * Unclaimed profiles are allowed, but are labelled as such and never presented as verified.
     */
    public function catalog(Request $request)
    {
        $data = $request->validate([
            'prefecture' => 'nullable|in:31,32,33,34,35',
            'city' => 'nullable|string|max:100',
            'category_id' => 'nullable|integer|min:1',
            'q' => 'nullable|string|max:100',
        ]);

        $query = ServiceProvider::query()
            ->where('status', 'active')
            ->where('catalog_status', 'published')
            ->whereNotNull('public_listing_approved_at')
            ->whereIn('prefecture_code', ['31', '32', '33', '34', '35'])
            ->whereNotNull('business_name')
            ->whereNotNull('category_id')
            ->where(function ($sub) {
                $sub->whereNull('cooling_period_until')
                    ->orWhere('cooling_period_until', '<=', now());
            });

        if (!empty($data['prefecture'])) {
            $query->where('prefecture_code', $data['prefecture']);
        }
        if (!empty($data['city'])) {
            $query->where('city', 'LIKE', '%' . $data['city'] . '%');
        }
        if (!empty($data['category_id'])) {
            $query->where('category_id', (int) $data['category_id']);
        }
        if (!empty($data['q'])) {
            $term = trim($data['q']);
            $query->where(function ($sub) use ($term) {
                $sub->where('business_name', 'LIKE', '%' . $term . '%')
                    ->orWhere('city', 'LIKE', '%' . $term . '%');
            });
        }

        $rows = $query->orderByDesc('quality_score')->paginate(20, [
            'id', 'business_name', 'category_id', 'prefecture_code', 'city',
            'website', 'claim_status', 'verification_level', 'source_name',
            'source_record_url', 'source_collected_at', 'public_listing_approved_at',
        ]);

        $rows->getCollection()->transform(function ($provider) {
            return [
                'id' => $provider->id,
                'business_name' => $provider->business_name,
                'category_id' => $provider->category_id,
                'prefecture_code' => $provider->prefecture_code,
                'city' => $provider->city,
                'website' => $provider->website,
                'claim_status' => $provider->claim_status,
                'claim_label' => $provider->claim_status === 'claimed'
                    ? 'Perfil reivindicado'
                    : 'Perfil não reivindicado',
                'verification_level' => $provider->verification_level,
                'verification_label' => $provider->verification_level === 'verified_identity'
                    ? 'Identidade verificada'
                    : ($provider->verification_level === 'verified_social'
                        ? 'Canal de contato confirmado'
                        : 'Ainda não verificado'),
                'source' => $provider->source_name,
                'source_record_url' => $provider->source_record_url,
                'source_collected_at' => $provider->source_collected_at,
            ];
        });

        return response()->json([
            'success' => true,
            'region' => 'Chugoku',
            'data' => $rows,
        ]);
    }

    public function professionals(Request $request)
    {
        $query = ServiceProvider::query()
            ->active()
            ->claimed()
            ->where('verification_level', 'verified_identity')
            ->where(function ($sub) {
                $sub->whereNull('cooling_period_until')
                    ->orWhere('cooling_period_until', '<=', now());
            });

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($sub) use ($search) {
                $sub->where('name', 'LIKE', '%' . $search . '%')
                    ->orWhere('business_name', 'LIKE', '%' . $search . '%')
                    ->orWhere('city', 'LIKE', '%' . $search . '%')
                    ->orWhere('ai_profile_summary_en', 'LIKE', '%' . $search . '%')
                    ->orWhere('ai_profile_summary_ja', 'LIKE', '%' . $search . '%');
            });
        }

        if ($city = trim((string) $request->query('city', ''))) {
            $query->where('city', 'LIKE', '%' . $city . '%');
        }

        $rows = $query->orderByDesc('quality_score')->limit(100)->get([
            'id', 'name', 'business_name', 'category_id', 'prefecture_code', 'city',
            'website', 'rating_avg', 'reviews_count', 'ai_profile_summary_en',
            'ai_profile_summary_ja', 'verification_level',
        ]);

        $data = $rows->map(function (ServiceProvider $provider) {
            return [
                'id' => $provider->id,
                'name' => $provider->business_name ?: $provider->name ?: 'Prestador',
                'business_name' => $provider->business_name,
                'category' => 'Serviço',
                'category_pt' => 'Categoria ' . ($provider->category_id ?: 'geral'),
                'category_id' => (string) $provider->category_id,
                'city' => $provider->city,
                'prefecture' => $provider->prefecture_code,
                'website' => $provider->website,
                'rating' => $provider->rating_avg > 0 ? (float) $provider->rating_avg : null,
                'review_count' => (int) $provider->reviews_count,
                'base_price_jpy' => null,
                'bio' => $provider->ai_profile_summary_en ?: $provider->ai_profile_summary_ja ?: '',
                'languages' => [],
                'verified' => true,
                'badges' => ['Identidade verificada'],
            ];
        })->values();

        return response()->json([
            'status' => 1,
            'total' => $data->count(),
            'data' => $data,
        ]);
    }

    public function storeRequest(Request $request)
    {
        $data = $request->validate([
            'session_id' => 'required|string|max:100|regex:/^[A-Za-z0-9._:-]+$/',
            'client_name' => 'required|string|max:120',
            'client_contact' => 'required|string|max:160',
            'city' => 'required|string|max:120',
            'service_title' => 'required|string|max:160',
            'service_details' => 'required|string|min:5|max:4000',
            'service_details_ja' => 'nullable|string|max:4000',
            'preferred_date' => 'nullable|string|max:100',
            'budget_estimate' => 'nullable|string|max:80',
            'professional_id' => 'nullable|integer',
            'privacy_consent' => 'required|accepted',
        ]);

        $providerId = null;
        if (!empty($data['professional_id'])) {
            $provider = ServiceProvider::query()
                ->active()
                ->claimed()
                ->where('verification_level', 'verified_identity')
                ->find($data['professional_id']);
            if (!$provider) {
                return response()->json([
                    'status' => 0,
                    'message' => 'O prestador selecionado não possui verificação concluída.',
                ], 422);
            }
            $providerId = $provider->id;
        }

        $protocol = 'MAISU-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6));
        $record = MaisuServiceRequest::create([
            'protocol' => $protocol,
            'session_hash' => hash('sha256', $data['session_id']),
            'client_name' => trim($data['client_name']),
            'client_contact' => trim($data['client_contact']),
            'city' => trim($data['city']),
            'service_title' => trim($data['service_title']),
            'service_details' => trim($data['service_details']),
            'service_details_ja' => $data['service_details_ja'] ?? null,
            'preferred_date' => $data['preferred_date'] ?? null,
            'budget_estimate' => $data['budget_estimate'] ?? null,
            'service_provider_id' => $providerId,
            'status' => 'received_manual_triage',
            'privacy_consent_at' => now(),
        ]);

        return response()->json([
            'status' => 1,
            'protocol' => $record->protocol,
            'message' => 'Solicitação registrada. Ela ainda não foi enviada ao prestador; a equipe precisa fazer a triagem manual.',
        ], 201);
    }

    public function requestHistory(Request $request)
    {
        $data = $request->validate([
            'session_id' => 'required|string|max:100|regex:/^[A-Za-z0-9._:-]+$/',
        ]);

        $rows = MaisuServiceRequest::query()
            ->where('session_hash', hash('sha256', $data['session_id']))
            ->latest()
            ->limit(100)
            ->get();

        return response()->json([
            'status' => 1,
            'total' => $rows->count(),
            'data' => $rows->map(function (MaisuServiceRequest $row) {
                $provider = $row->service_provider_id
                    ? ServiceProvider::find($row->service_provider_id)
                    : null;

                return [
                    'protocol' => $row->protocol,
                    'created_at' => $row->created_at,
                    'status' => $row->status,
                    'status_label_pt' => $row->status === 'received_manual_triage'
                        ? 'Recebida — aguardando triagem manual'
                        : 'Em processamento',
                    'client' => [
                        'name' => $row->client_name,
                        'city' => $row->city,
                        'preferred_date' => $row->preferred_date,
                    ],
                    'professional' => [
                        'name' => $provider ? ($provider->business_name ?: $provider->name) : 'Equipe MaisuApp — triagem manual',
                    ],
                    'service_details' => [
                        'title' => $row->service_title,
                        'description_pt' => $row->service_details,
                        'description_ja' => $row->service_details_ja,
                        'budget_estimate' => $row->budget_estimate,
                    ],
                ];
            })->values(),
        ]);
    }

    public function storeProviderSignup(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'category' => 'required|string|max:80',
            'city' => 'required|string|max:120',
            'contact' => 'required|string|max:160',
            'email' => 'nullable|email|max:160',
            'experience' => 'nullable|string|max:100',
            'base_price_jpy' => 'nullable|integer|min:1|max:100000000',
            'description' => 'required|string|min:5|max:3000',
            'privacy_consent' => 'required|accepted',
        ]);

        $signup = MaisuProviderSignup::create([
            'id' => (string) Str::uuid(),
            'name' => trim($data['name']),
            'category' => trim($data['category']),
            'city' => trim($data['city']),
            'contact' => trim($data['contact']),
            'email' => $data['email'] ?? null,
            'experience' => $data['experience'] ?? null,
            'base_price_jpy' => $data['base_price_jpy'] ?? null,
            'description' => trim($data['description']),
            'status' => 'pending_verification',
            'privacy_consent_at' => now(),
        ]);

        return response()->json([
            'status' => 1,
            'signup_id' => $signup->id,
            'message' => 'Cadastro recebido para análise. O perfil não será publicado antes da verificação manual.',
        ], 201);
    }

    public function translatePhrase(Request $request)
    {
        $data = $request->validate([
            'text' => 'required|string|max:1000',
            'target_lang' => 'nullable|in:ja,pt,en',
        ]);

        $key = Str::lower(Str::ascii($data['text']));
        $key = trim(preg_replace('/[^a-z0-9\s]/', '', $key));
        $phrases = [
            'ola' => 'こんにちは。',
            'bom dia' => 'おはようございます。',
            'boa tarde' => 'こんにちは。',
            'boa noite' => 'こんばんは。',
            'obrigado' => 'ありがとうございます。',
            'obrigada' => 'ありがとうございます。',
            'quanto tempo demora o servico' => '作業にはどのくらい時間がかかりますか？',
            'voce emite nota ou recibo' => '領収書を発行していただけますか？',
            'esta disponivel no sabado' => '土曜日はご対応可能でしょうか？',
        ];

        if (!isset($phrases[$key])) {
            return response()->json([
                'status' => 0,
                'message' => 'Frase não encontrada no glossário. A tradução automática ainda não está configurada.',
            ], 503);
        }

        return response()->json([
            'status' => 1,
            'translated_text' => $phrases[$key],
            'translation_type' => 'phrasebook',
        ]);
    }
}
