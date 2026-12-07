<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateMobileAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! config('mobile.server_mode');
    }

    protected function prepareForValidation(): void
    {
        foreach (['owner', 'participant'] as $account) {
            $fields = $this->input($account, []);
            if (is_array($fields) && isset($fields['username']) && is_string($fields['username'])) {
                $fields['username'] = Str::lower(trim($fields['username']));
                $this->merge([$account => $fields]);
            }
        }
    }

    public function rules(): array
    {
        $owner = User::query()->where('mobile_role', User::MOBILE_ROLE_OWNER)->first();
        $participant = User::query()->where('mobile_role', User::MOBILE_ROLE_PARTICIPANT)->first();

        return [
            'owner.name' => ['required', 'string', 'max:100'],
            'owner.username' => ['required', 'string', 'min:2', 'max:50', 'alpha_dash:ascii', Rule::unique('users', 'username')->ignore($owner?->id)],
            'owner.password' => [$owner === null ? 'required' : 'nullable', 'string', 'min:12', 'confirmed'],
            'owner.password_confirmation' => [$owner === null ? 'required' : 'nullable', 'string'],
            'participant.name' => ['required', 'string', 'max:100'],
            'participant.username' => ['required', 'string', 'min:2', 'max:50', 'alpha_dash:ascii', Rule::unique('users', 'username')->ignore($participant?->id)],
            'participant.participant_id' => ['required', 'integer', Rule::exists('participants', 'id')->where('active', true)],
            'participant.password' => [$participant === null ? 'required' : 'nullable', 'string', 'min:12', 'confirmed'],
            'participant.password_confirmation' => [$participant === null ? 'required' : 'nullable', 'string'],
            'mobile_sync_url' => ['nullable', 'string', 'max:2048', 'url', 'starts_with:https://'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $ownerUsername = $this->string('owner.username')->toString();
            $participantUsername = $this->string('participant.username')->toString();

            if ($ownerUsername !== '' && $ownerUsername === $participantUsername) {
                $validator->errors()->add('participant.username', 'Escolha um login diferente para cada pessoa.');
            }

            if (config('mobile.server_mode')) {
                $validator->errors()->add('owner.username', 'Os acessos pelo celular são configurados no aplicativo do computador.');
            }
        }];
    }
}
