<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    /**
     * Roles from the CDC (section 2). Signers are not accounts: they act through tokenized links.
     */
    public const ROLES = ['admin', 'rh', 'validator', 'requester'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ROLES as $role) {
            Role::findOrCreate($role);
        }

        $demoUsers = [
            ['Admin Modèles', 'admin@hackrh.local', 'admin'],
            ['Gestionnaire RH', 'rh@hackrh.local', 'rh'],
            ['Validateur', 'validator@hackrh.local', 'validator'],
            ['Demandeur', 'requester@hackrh.local', 'requester'],
        ];

        foreach ($demoUsers as [$name, $email, $role]) {
            $user = User::firstOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => 'password', 'email_verified_at' => now()],
            );
            $user->syncRoles([$role]);
        }

        $this->call(DemoTemplateSeeder::class);
    }
}
