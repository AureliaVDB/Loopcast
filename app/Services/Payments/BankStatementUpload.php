<?php

namespace App\Services\Payments;

use App\Jobs\DeliverOutboxEvents;
use App\Models\BankStatement;
use App\Models\User;
use App\Services\Automation\Outbox;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Finance uploads a KBC export in the panel. Laravel checks and stores it, then sends the event
 * `bank.uploaded` to n8n (workflow 5), which starts the import and mails the result.
 *
 * Decision: the check happens before anything is kept. Why: a wrong file (another account, a
 * personal export, an Excel file) should not sit on the server with someone's bank data in it.
 */
final class BankStatementUpload
{
    public function __construct(private readonly Outbox $outbox) {}

    /**
     * @param  string  $path  the uploaded file on BankStatement::DISK
     *
     * @throws DomainException with a message for finance; the file is deleted then
     */
    public function store(string $path, string $fileName, ?User $user): BankStatement
    {
        $disk = Storage::disk(BankStatement::DISK);

        $problem = KbcStatement::problem($disk->path($path), (string) config('loopcast.company.iban'));
        $hash = $problem === null ? (string) hash_file('sha256', $disk->path($path)) : '';
        $earlier = $hash !== '' ? BankStatement::where('sha256', $hash)->first() : null;
        if ($earlier !== null) {
            $problem = "This file was already uploaded on {$earlier->created_at->format('d/m/Y H:i')}.";
        } elseif ($problem === null && $hash === '') {
            $problem = 'The file cannot be read.';
        }
        if ($problem !== null) {
            $disk->delete($path);

            throw new DomainException($problem);
        }

        $target = BankStatement::DIRECTORY.'/'.Str::uuid().'.csv';
        $disk->move($path, $target);

        $statement = DB::transaction(function () use ($user, $fileName, $target, $hash) {
            $statement = BankStatement::create([
                'uploaded_by' => $user?->id,
                'file_name' => mb_substr(basename($fileName), 0, 200),
                'path' => $target,
                'sha256' => $hash,
                'status' => BankStatement::UPLOADED,
            ]);
            $this->outbox->record('bank.uploaded', $statement);   // same transaction: no upload without its event

            return $statement;
        });

        DeliverOutboxEvents::dispatchAfterResponse();

        return $statement;
    }

    /** A failed import, after the cause was fixed: send the event again, so n8n runs it again. */
    public function retry(BankStatement $statement): void
    {
        if ($statement->status !== BankStatement::FAILED) {
            throw new DomainException('Only a failed import can be started again.');
        }
        $this->outbox->record('bank.uploaded', $statement);
        DeliverOutboxEvents::dispatchAfterResponse();
    }
}
