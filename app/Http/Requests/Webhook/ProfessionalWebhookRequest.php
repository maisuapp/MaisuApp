<?php

declare(strict_types=1);

namespace App\Http\Requests\Webhook;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

class ProfessionalWebhookRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Authorized by VerifyWebhookSignature middleware
    }

    /**
     * Prepare data for validation to handle various SaaS wrapper formats
     * (e.g. Apify uses direct array or 'data', Browse AI uses 'items' or 'results').
     */
    protected function prepareForValidation(): void
    {
        $all = $this->all();

        // If top-level array was posted directly without key wrapper
        if (array_is_list($all) && !empty($all)) {
            $this->merge(['items' => $all]);
            return;
        }

        if (empty($all['items'])) {
            if (!empty($all['data']) && is_array($all['data'])) {
                $this->merge(['items' => array_is_list($all['data']) ? $all['data'] : [$all['data']]]);
            } elseif (!empty($all['results']) && is_array($all['results'])) {
                $this->merge(['items' => array_is_list($all['results']) ? $all['results'] : [$all['results']]]);
            } elseif (!empty($all['name']) || !empty($all['business_name'])) {
                $this->merge(['items' => [$all]]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'source_name' => ['nullable', 'string', 'max:50'],
            'items' => ['required', 'array', 'max:100'],
            'items.*.url' => ['nullable', 'string', 'max:500'],
            'items.*.website' => ['nullable', 'string', 'max:500'],
            'items.*.name' => ['nullable', 'string', 'max:255'],
            'items.*.business_name' => ['nullable', 'string', 'max:255'],
            'items.*.phone' => ['nullable', 'string', 'max:50'],
            'items.*.contact_phone' => ['nullable', 'string', 'max:50'],
            'items.*.prefecture' => ['nullable', 'string', 'max:100'],
            'items.*.prefecture_code' => ['nullable', 'string', 'max:10'],
            'items.*.address' => ['nullable', 'string'],
        ];
    }

    /**
     * Handle a failed validation attempt.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Validation error on incoming professional webhook payload.',
            'errors' => $validator->errors(),
        ], Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /**
     * Get validated normalized list of items.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getItems(): array
    {
        return (array) $this->input('items', []);
    }

    /**
     * Identify the incoming source origin name.
     */
    public function getSourceName(): string
    {
        return (string) (
            $this->input('source_name')
            ?? $this->input('source')
            ?? $this->header('X-Scraper-Source')
            ?? 'apify_webhook'
        );
    }
}
