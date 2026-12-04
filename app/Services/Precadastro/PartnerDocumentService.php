<?php

namespace App\Services\Precadastro;

use App\Models\ParceiroDocumento;
use App\Models\ParceiroPrecadastro;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PartnerDocumentService
{
    public const MAX_BYTES = 10485760; // 10 MB

    private const ALLOWED_MIMES = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    public function getDiskName(): string
    {
        return (string) env('PRECADASTRO_DOCS_DISK', 'local');
    }

    public function armazenar(
        ParceiroPrecadastro $precadastro,
        UploadedFile $file,
        string $tipoDocumento,
        ?string $rotulo = null,
        string $enviadoPor = 'CLIENTE',
        ?int $usuarioId = null
    ): ParceiroDocumento {
        if (!$file->isValid()) {
            throw new InvalidArgumentException('Falha no upload do arquivo. Tente novamente.');
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('O arquivo deve ter no máximo 10 MB.');
        }

        $realPath = $file->getRealPath();
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeReal = $finfo->file($realPath) ?: '';

        if (!isset(self::ALLOWED_MIMES[$mimeReal])) {
            throw new InvalidArgumentException("Formato não permitido ({$mimeReal}). Envie apenas PDF, JPG ou PNG.");
        }

        $ext = self::ALLOWED_MIMES[$mimeReal];
        $disco = $this->getDiskName();
        $caminho = "precadastros/{$precadastro->id}/" . Str::uuid()->toString() . ".{$ext}";
        $sha256 = hash_file('sha256', $realPath);

        $stream = fopen($realPath, 'rb');
        try {
            Storage::disk($disco)->put($caminho, $stream, ['visibility' => 'private']);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return ParceiroDocumento::create([
            'precadastro_id' => $precadastro->id,
            'tipo_documento' => $tipoDocumento,
            'rotulo_documento' => $rotulo,
            'disco' => $disco,
            'caminho' => $caminho,
            'nome_original' => mb_substr((string) $file->getClientOriginalName(), 0, 255),
            'mime_real' => $mimeReal,
            'tamanho_bytes' => $size,
            'hash_sha256' => $sha256,
            'enviado_por' => $enviadoPor,
            'usuario_id' => $usuarioId,
        ]);
    }

    public function stream(ParceiroDocumento $documento): StreamedResponse
    {
        $disk = Storage::disk($documento->disco ?: 'local');
        abort_unless($disk->exists($documento->caminho), 404, 'Arquivo não encontrado no armazenamento.');

        $safeName = preg_replace('/[^A-Za-z0-9_\-. ]/', '_', (string) $documento->nome_original);

        return $disk->response($documento->caminho, $safeName, [
            'Content-Type' => $documento->mime_real ?: 'application/octet-stream',
            'Content-Disposition' => "inline; filename=\"{$safeName}\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function remover(ParceiroDocumento $documento): void
    {
        $disk = Storage::disk($documento->disco ?: 'local');
        if ($documento->caminho && $disk->exists($documento->caminho)) {
            $disk->delete($documento->caminho);
        }
        $documento->delete();
    }
}
