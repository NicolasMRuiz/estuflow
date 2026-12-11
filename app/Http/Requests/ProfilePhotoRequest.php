<?php

namespace App\Http\Requests;

use App\Account\ProfilePhotos;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class ProfilePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User && $this->user()->hasVerifiedEmail();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['photo' => ['bail', 'required', 'file', 'max:2048', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=4096,max_height=4096']];
    }

    /** @return list<\Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), ['photo', '_token']) !== []) {
                $validator->errors()->add('photo', 'Esta operación sólo permite cambiar tu foto de perfil.');
            }
            $file = $this->file('photo');
            if (! $validator->errors()->has('photo') && $file instanceof UploadedFile) {
                $dimensions = @getimagesize($file->getPathname());
                if ($dimensions === false || $dimensions[0] * $dimensions[1] > ProfilePhotos::MAX_PIXELS) {
                    $validator->errors()->add('photo', 'La imagen debe tener como máximo 12 megapíxeles.');
                }
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'photo.required' => 'Elegí una imagen para tu perfil.',
            'photo.file' => 'Elegí un archivo de imagen válido.',
            'photo.uploaded' => 'No se pudo subir la imagen. Comprobá que pese como máximo 2 MB e intentá nuevamente.',
            'photo.max' => 'La imagen debe pesar como máximo 2 MB.',
            'photo.mimetypes' => 'Sólo se aceptan imágenes JPEG, PNG o WebP. No se aceptan SVG, GIF ni PDF.',
            'photo.dimensions' => 'La imagen debe tener como máximo 4096 píxeles por lado.',
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('profile.index').'#foto-de-perfil';
    }
}
