<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A KBC CSV uploaded by finance. The upload only stores the file; n8n workflow 5 starts the
 * import, Laravel reads and matches it (App\Services\Payments\BankStatementImport).
 *
 * @property int $id
 * @property ?int $uploaded_by
 * @property string $file_name
 * @property ?string $path
 * @property string $sha256
 * @property string $status
 * @property ?array<string, int> $summary
 * @property ?string $error
 * @property ?Carbon $imported_at
 * @property Carbon $created_at
 * @property-read ?User $uploader
 */
#[Fillable(['uploaded_by', 'file_name', 'path', 'sha256', 'status', 'summary', 'error', 'imported_at'])]
class BankStatement extends Model
{
    public const UPLOADED = 'uploaded';

    public const IMPORTING = 'importing';

    public const DONE = 'done';

    public const FAILED = 'failed';

    /** Private: the file holds customer names and account numbers. */
    public const DISK = 'local';

    public const DIRECTORY = 'bank-statements';

    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'imported_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
