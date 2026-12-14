<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user('admin');
        if (! $user) {
            return false;
        }

        return $this->isMethod('post')
            ? $user->can('permissions.create')
            : $user->can('permissions.edit');
    }

    public function rules(): array
    {
        $permissionId = $this->route('permission');
        if (is_object($permissionId)) {
            $permissionId = $permissionId->id;
        }

        return [
            'name' => [
                'required',
                'string',
                'max:120',
                'regex:/^[a-z0-9_]+\.[a-z0-9_]+$/',
                Rule::unique('permissions', 'name')
                    ->where('guard_name', 'admin')
                    ->ignore($permissionId),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.regex' => 'Permission name must follow the module.action convention (lowercase letters, numbers, underscores).',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge(['name' => strtolower(trim((string) $this->input('name')))]);
        }
    }
}
