<?php

namespace App\Models;

use App\Support\PersonName;
use Illuminate\Database\Eloquent\Model;

class StudentWhitelist extends Model
{
    protected $table = 'student_whitelist';

    protected $fillable = [
        'student_id',
        'first_name',
        'middle_name',
        'last_name',
        'gender',
        'program',
        'email',
        'contact_number',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $student): void {
            $student->first_name  = PersonName::collapse($student->first_name);
            $student->middle_name = PersonName::normalizeMiddle($student->middle_name) ?? '';
            $student->last_name   = PersonName::collapse($student->last_name);
        });
    }

    public function getNameAttribute(): string
    {
        return PersonName::compose($this->first_name, $this->middle_name, $this->last_name);
    }

    public static function findByStudentId(string $studentId): ?self
    {
        return static::query()->where('student_id', $studentId)->first();
    }

    public static function notListedMessage(): string
    {
        return 'Student record not found in the official student list. Only officially enrolled students can request a leave. Please contact the Student Affairs and Services Office (SASO).';
    }

    public static function matchStudentRecord(string $studentId, string $firstName, string $lastName): ?self
    {
        $record = static::findByStudentId(trim($studentId));
        if (! $record) {
            return null;
        }

        $inputLast = mb_strtolower(trim($lastName), 'UTF-8');
        $dbLast = mb_strtolower(trim($record->last_name), 'UTF-8');

        if ($inputLast !== $dbLast) {
            return null;
        }

        $inputFirst = mb_strtolower(trim($firstName), 'UTF-8');
        $dbFirst = mb_strtolower(trim($record->first_name), 'UTF-8');

        if ($inputFirst !== $dbFirst && ! str_contains($dbFirst, $inputFirst) && ! str_contains($inputFirst, $dbFirst)) {
            return null;
        }

        return $record;
    }

    public static function findByEmail(?string $email): ?self
    {
        $email = strtolower(trim((string) $email));
        if ($email === '') {
            return null;
        }

        return static::query()->whereRaw('LOWER(email) = ?', [$email])->first();
    }

    public function matchesIdentityName(string $firstName, ?string $middleName, string $lastName): bool
    {
        $norm = fn (?string $val) => mb_strtolower(PersonName::collapse($val), 'UTF-8');

        $targetFirst  = $norm($firstName);
        $targetLast   = $norm($lastName);
        $dbFirst      = $norm($this->first_name);
        $dbLast       = $norm($this->last_name);

        if ($targetLast !== $dbLast || $targetFirst !== $dbFirst) {
            return false;
        }

        $targetMiddle = $norm(PersonName::normalizeMiddle($middleName));
        $dbMiddle     = $norm(PersonName::normalizeMiddle($this->middle_name));

        return $targetMiddle === '' || $dbMiddle === '' || $targetMiddle === $dbMiddle;
    }
}
