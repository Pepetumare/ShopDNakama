<?php

namespace App\Http\Requests\Housekeeping;

use App\Support\CategoryIconCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $slug = $this->input('slug');
        $name = $this->input('name');
        if ($slug === null || is_string($slug)) {
            $this->merge(['slug' => filled($slug) ? Str::slug($slug) : ($this->route('category')?->slug ?? Str::slug(is_string($name) ? $name : ''))]);
        }

        if (! $this->has('image_source')) {
            $category = $this->route('category');
            $source = $this->hasFile('image') ? 'custom' : ($this->boolean('remove_image') ? 'none' : ($category?->image_source
                ?? ($category?->image ? 'custom' : 'none')));

            $this->merge(['image_source' => $source]);
        }
    }

    public function rules(): array
    {
        $allowedIcons = CategoryIconCatalog::availableKeys();
        $currentIcon = $this->route('category')?->icon_key;
        if ($currentIcon) {
            $allowedIcons[] = $currentIcon;
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('categories')->ignore($this->route('category'))],
            'description' => ['nullable', 'string', 'max:20000'],
            'image_source' => ['required', Rule::in(['icon', 'custom', 'none'])],
            'icon_key' => ['nullable', 'string', Rule::in(array_unique($allowedIcons)), Rule::requiredIf($this->input('image_source') === 'icon'), 'prohibited_unless:image_source,icon'],
            'image' => ['nullable', ...($this->input('image_source') === 'custom' ? ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'] : ['prohibited'])],
            'remove_image' => ['sometimes', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:2147483647'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $category = $this->route('category');
            if ($this->input('image_source') === 'custom' && ! $this->hasFile('image') && (! $category?->image || $this->boolean('remove_image'))) {
                $validator->errors()->add('image', 'Sube una imagen personalizada o elige un icono del paquete o ninguna imagen.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'slug.unique' => 'Este slug ya está en uso.',
            'slug.regex' => 'Usa letras minúsculas, números y guiones en el slug.',
            'image.image' => 'Selecciona una imagen válida.',
            'image.mimes' => 'La imagen debe ser JPG, PNG o WebP.',
            'image.max' => 'La imagen no puede superar los 5 MB.',
            'sort_order.min' => 'El orden no puede ser negativo.',
        ];
    }
}
