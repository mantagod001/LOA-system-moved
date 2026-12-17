<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class StaffUsersSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('12345678');

        $dcs = Department::query()->where('code', 'DCS')->first();
        $dte = Department::query()->where('code', 'DTE')->first();
        $htm = Department::query()->where('code', 'HTM')->orWhere('code', 'DBM')->first();
        $doe = Department::query()->where('code', 'DOE')->first();
        $dit = Department::query()->where('code', 'DIT')->first();

        $beed     = Program::query()->where('code', 'BEED')->first();
        $bsedMath = Program::query()->where('code', 'BSED-MATH')->first();
        $bsedSci  = Program::query()->where('code', 'BSED-SCI')->first();
        $bped     = Program::query()->where('code', 'BPED')->first();
        $btvted   = Program::query()->where('code', 'BTVTED')->first();

        $users = [
            [
                'first_name' => 'System',
                'middle_name' => null,
                'last_name' => 'Administrator',
                'email' => 'admin@evsu.edu.ph',
                'role' => UserRole::Administrator,
                'department_id' => null,
                'program_id' => null,
            ],
            [
                'first_name' => 'Glenda',
                'middle_name' => 'M.',
                'last_name' => 'Barquin, Ph.D.',
                'email' => 'dte.beed.coord@evsu.edu.ph',
                'role' => UserRole::ProgramCoordinator,
                'department_id' => $dte?->id,
                'program_id' => $beed?->id,
            ],
            [
                'first_name' => 'Hyacinth',
                'middle_name' => 'T.',
                'last_name' => 'Gallarde, MAEd',
                'email' => 'dte.bsed.math@evsu.edu.ph',
                'role' => UserRole::ProgramCoordinator,
                'department_id' => $dte?->id,
                'program_id' => $bsedMath?->id,
            ],
            [
                'first_name' => 'Kristine Lovele',
                'middle_name' => 'E.',
                'last_name' => 'Navarrete, RMT, MATMRS',
                'email' => 'dte.bsed.sci@evsu.edu.ph',
                'role' => UserRole::ProgramCoordinator,
                'department_id' => $dte?->id,
                'program_id' => $bsedSci?->id,
            ],
            [
                'first_name' => 'Guillermo',
                'middle_name' => 'M.',
                'last_name' => 'Sodomia, Ed.D.',
                'email' => 'dte.bped@evsu.edu.ph',
                'role' => UserRole::ProgramCoordinator,
                'department_id' => $dte?->id,
                'program_id' => $bped?->id,
            ],
            [
                'first_name' => 'Arnie',
                'middle_name' => 'M.',
                'last_name' => 'Candiente, Ph.D.',
                'email' => 'dte.btvted@evsu.edu.ph',
                'role' => UserRole::ProgramCoordinator,
                'department_id' => $dte?->id,
                'program_id' => $btvted?->id,
            ],
            [
                'first_name' => 'Joseph Jaymel',
                'middle_name' => 'S.',
                'last_name' => 'Morpos',
                'email' => 'dcs.head@evsu.edu.ph',
                'role' => UserRole::DepartmentHead,
                'department_id' => $dcs?->id,
                'program_id' => null,
            ],
            [
                'first_name' => 'Guillermo',
                'middle_name' => 'M.',
                'last_name' => 'Sodomia',
                'email' => 'dte.head@evsu.edu.ph',
                'role' => UserRole::DepartmentHead,
                'department_id' => $dte?->id,
                'program_id' => null,
            ],
            [
                'first_name' => 'Lyra',
                'middle_name' => null,
                'last_name' => 'Calvez',
                'email' => 'htm.head@evsu.edu.ph',
                'role' => UserRole::DepartmentHead,
                'department_id' => $htm?->id,
                'program_id' => null,
            ],
            [
                'first_name' => 'Engr. Ruderico',
                'middle_name' => 'M.',
                'last_name' => 'Endriano',
                'email' => 'doe.head@evsu.edu.ph',
                'role' => UserRole::DepartmentHead,
                'department_id' => $doe?->id,
                'program_id' => null,
            ],
            [
                'first_name' => 'Alan Reynaldo',
                'middle_name' => 'E.',
                'last_name' => 'Mabitad',
                'email' => 'dit.head@evsu.edu.ph',
                'role' => UserRole::DepartmentHead,
                'department_id' => $dit?->id,
                'program_id' => null,
            ],
            [
                'first_name' => 'Joergen',
                'middle_name' => 'T.',
                'last_name' => 'Arradaza',
                'email' => 'saso@evsu.edu.ph',
                'role' => UserRole::SasoOfficer,
                'department_id' => null,
                'program_id' => null,
            ],
            [
                'first_name' => 'Maricel',
                'middle_name' => 'A.',
                'last_name' => 'Gomez',
                'email' => 'director@evsu.edu.ph',
                'role' => UserRole::CampusDirector,
                'department_id' => null,
                'program_id' => null,
            ],
            [
                'first_name' => 'Jonnah',
                'middle_name' => 'R.',
                'last_name' => 'Benitez',
                'email' => 'registrar@evsu.edu.ph',
                'role' => UserRole::Registrar,
                'department_id' => null,
                'program_id' => null,
            ],
            [
                'first_name' => 'Charlene',
                'middle_name' => null,
                'last_name' => 'Pita',
                'email' => 'guidance@evsu.edu.ph',
                'role' => UserRole::Guidance,
                'department_id' => null,
                'program_id' => null,
            ],
        ];

        foreach ($users as $record) {
            $user = User::query()->where('email', $record['email'])->first();

            if ($user) {
                $user->update([
                    'first_name'    => $record['first_name'],
                    'middle_name'   => $record['middle_name'],
                    'last_name'     => $record['last_name'],
                    'role'          => $record['role'],
                    'department_id' => $record['department_id'],
                    'program_id'    => $record['program_id'] ?? null,
                ]);
                continue;
            }

            User::query()->create([
                'first_name'              => $record['first_name'],
                'middle_name'             => $record['middle_name'],
                'last_name'               => $record['last_name'],
                'email'                   => $record['email'],
                'password'                => $password,
                'role'                    => $record['role'],
                'department_id'           => $record['department_id'],
                'program_id'              => $record['program_id'] ?? null,
                // Seeded accounts are pre-activated — no invitation flow needed.
                'invitation_accepted_at'  => now(),
                'email_verified_at'       => now(),
            ]);
        }
    }
}
