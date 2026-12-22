<?php

namespace Fisal\Otp\Commands;

use Carbon\Carbon;
use Fisal\Otp\Models\Otp;
use Illuminate\Console\Command;

class CleanOtps extends Command
{
    protected $signature = 'otp:clean';

    protected $description = 'Clean OTP database, remove expired or invalid OTPs.';

    public function handle(): int
    {
        try {
            $invalidCount = Otp::query()->where('valid', false)->delete();
            $expiredCount = Otp::query()
                ->where(fn ($query) => $query->where('expires_at', '<=', Carbon::now())->orWhereNull('expires_at'))
                ->delete();

            $this->info("Invalid tokens deleted: {$invalidCount}");
            $this->info("Expired tokens deleted: {$expiredCount}");

            return 0;
        } catch (\Throwable $e) {
            $this->error("Error:: {$e->getMessage()}");
            return 1;
        }
    }
}
