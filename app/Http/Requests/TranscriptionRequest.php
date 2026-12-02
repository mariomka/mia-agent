<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Http\UploadedFile;
use Laravel\Ai\Files\Base64Audio;

final class TranscriptionRequest extends ActiveSessionRequest
{
    /**
     * Matches PHP's default upload_max_filesize; the recorder stops long before reaching it.
     */
    public const int MAX_AUDIO_KILOBYTES = 2048;

    /**
     * Detected MIME type to the extension the provider uses to decode the file. Browsers record WebM
     * (Chrome, Firefox) or MP4 (Safari), which content sniffing may report as video.
     */
    private const array AUDIO_EXTENSIONS = [
        'audio/webm' => 'webm',
        'video/webm' => 'webm',
        'audio/ogg' => 'ogg',
        'audio/mp4' => 'mp4',
        'video/mp4' => 'mp4',
        'audio/x-m4a' => 'm4a',
        'audio/mpeg' => 'mp3',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
    ];

    public function audio(): Base64Audio
    {
        /** @var UploadedFile $file */
        $file = $this->file('audio');
        $mimeType = (string) $file->getMimeType();

        return Base64Audio::fromUpload($file, $mimeType)->as('recording.'.self::AUDIO_EXTENSIONS[$mimeType]);
    }

    /**
     * @return array<string, list<string>>
     */
    protected function payloadRules(): array
    {
        return [
            'audio' => ['required', 'file', 'max:'.self::MAX_AUDIO_KILOBYTES, 'mimetypes:'.implode(',', array_keys(self::AUDIO_EXTENSIONS))],
        ];
    }
}
