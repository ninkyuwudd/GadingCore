<?php

namespace App\Console\Commands;

use App\Constants\Role;
use App\Entities\User;
use Illuminate\Console\Command;

class syncUserTechnician extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:sync-user-technician';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $users = User::where('type', Role::TYPE_TECH)->doesntHave('technician')->get();

        foreach ($users as $user) {
            $user->technician()->create([]);
        }
    }
}
