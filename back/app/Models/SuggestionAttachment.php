<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Lms\AttachmentDelivery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class SuggestionAttachment extends Model
{
    protected $guarded = ['id'];

    public function temporaryUrl(): string
    {
        return Storage::disk($this->disk)->temporaryUrl($this->path,
            now()->addMinutes(config('lms.attachment_url_ttl_minutes')),
            ['ResponseContentDisposition' => app(AttachmentDelivery::class)->contentDisposition($this->mime_type, $this->name)]);
    }
}
