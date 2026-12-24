<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Exceptions\DecoderException;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Interfaces\ImageManagerInterface;

class LeitorDeImagem
{
    public function __construct(private readonly ImageManagerInterface $imageManager) {}

    public function ler(UploadedFile $arquivo, string $campo): ImageInterface
    {
        try {
            return $this->imageManager->decode($arquivo->get());
        } catch (DecoderException) {
            throw ValidationException::withMessages([$campo => 'validation.imagem.file']);
        }
    }
}
