<?php

namespace App\Enums;

enum UserRole: string
{
    case Administrator = 'administrator';
    case ProgramCoordinator = 'program_coordinator';
    case DepartmentHead = 'department_head';
    case SasoOfficer = 'saso_officer';
    case CampusDirector = 'campus_director';
    case Registrar = 'registrar';
    case Guidance = 'guidance';

    public function label(): string
    {
        return match ($this) {
            self::Administrator => 'System Administrator',
            self::ProgramCoordinator => 'Program Coordinator',
            self::DepartmentHead => 'Department Head',
            self::SasoOfficer => 'SASO Officer',
            self::CampusDirector => 'Campus Director',
            self::Registrar => 'Registrar',
            self::Guidance => 'Guidance Office',
        };
    }

    public function needsDepartment(): bool
    {
        return $this === self::DepartmentHead;
    }

    public function needsProgram(): bool
    {
        return $this === self::ProgramCoordinator;
    }

    public function is(self $other): bool
    {
        return $this === $other;
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Administrator => 'bg-purple-100 text-purple-800 border-purple-300',
            self::ProgramCoordinator => 'bg-indigo-100 text-indigo-800 border-indigo-300',
            self::DepartmentHead => 'bg-blue-100 text-blue-800 border-blue-300',
            self::SasoOfficer => 'bg-amber-100 text-amber-800 border-amber-300',
            self::CampusDirector => 'bg-emerald-100 text-emerald-800 border-emerald-300',
            self::Registrar => 'bg-teal-100 text-teal-800 border-teal-300',
            self::Guidance => 'bg-sky-100 text-sky-800 border-sky-300',
        };
    }
}
