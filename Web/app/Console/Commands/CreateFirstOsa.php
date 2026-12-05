<?php

namespace App\Console\Commands;

use App\Services\AdminAssignmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateFirstOsa extends Command
{
    protected $signature = 'eaes:create-first-osa {email} {name}';

    protected $description = 'Provision the first OSA administrator for Eventia';

    public function handle(AdminAssignmentService $assignments): int
    {
        try {
            $data = Validator::make([
                'email' => mb_strtolower(trim($this->argument('email'))),
                'name' => trim($this->argument('name')),
            ], [
                'email' => ['required', 'email', 'max:255'],
                'name' => ['required', 'string', 'max:255'],
            ])->validate();

            $assignment = $assignments->bootstrapOsa($data['email'], $data['name']);
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("OSA access activated for {$assignment->user->email}.");

        return self::SUCCESS;
    }
}
