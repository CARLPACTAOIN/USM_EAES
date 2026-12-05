<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Program;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProgramManagementService
{
    public function save(array $data, User $actor, ?Program $program = null): Program
    {
        return DB::transaction(function () use ($data, $actor, $program): Program {
            $action = $program ? 'update-program' : 'create-program';
            $program ??= new Program;
            $program->fill($data)->save();

            AuditLog::create([
                'target_id' => $program->id,
                'admin_id' => $actor->id,
                'action' => $action,
                'details' => $program->only(['department_id', 'name', 'code', 'status']),
            ]);

            return $program;
        });
    }
}
