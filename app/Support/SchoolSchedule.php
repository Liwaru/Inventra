<?php

namespace App\Support;

use App\Models\Borrowing;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class SchoolSchedule
{
    public const LABELS = [1 => 'Sesi 1', 2 => 'Sesi 2', 3 => 'Sesi 3', 4 => 'Sesi 4', 5 => 'Sesi 5'];

    public const STATUS_LABELS = [
        'not_started' => 'Belum Mulai',
        'ongoing' => 'Berlangsung',
        'school_break' => 'Istirahat',
        'awaiting_handover' => 'Menunggu Serah Terima',
        'awaiting_return' => 'Menunggu Pengembalian',
        'missed' => 'Jadwal Terlewat',
        'late' => 'Terlambat',
    ];

    public static function fromInput(array $data): array
    {
        if (! isset($data['school_date'])) {
            return ['starts_at' => SchoolTime::input($data['starts_at']), 'due_at' => SchoolTime::input($data['due_at'])];
        }

        $date = $data['school_date'];
        $start = (int) $data['start_session'];
        $end = (int) $data['end_session'];
        if (! isset(self::LABELS[$start], self::LABELS[$end]) || $start > $end) {
            throw new \InvalidArgumentException('The start and end must define an inclusive range of school sessions.');
        }
        $bells = self::sessions();

        return [
            'school_date' => $date,
            'start_session' => $start,
            'end_session' => $end,
            'starts_at' => SchoolTime::input($date.'T'.$bells[$start]['start']),
            'due_at' => SchoolTime::input($date.'T'.$bells[$end]['end']),
            'session_schedule' => $bells,
        ];
    }

    public static function sessions(): array
    {
        $saved = DB::table('school_session_settings')->where('id', 1)->value('sessions');

        return $saved === null ? config('school.sessions') : json_decode($saved, true, flags: JSON_THROW_ON_ERROR);
    }

    public static function currentSession(DateTimeInterface $instant, array $sessions): ?int
    {
        $time = CarbonImmutable::instance($instant)->timezone(SchoolTime::ZONE)->format('H:i');
        foreach ($sessions as $number => $session) {
            if ($time >= $session['start'] && $time < $session['end']) {
                return (int) $number;
            }
        }

        return null;
    }

    public static function inBreak(DateTimeInterface $instant, array $sessions): bool
    {
        $time = CarbonImmutable::instance($instant)->timezone(SchoolTime::ZONE)->format('H:i');

        return $time >= $sessions[1]['start'] && $time < $sessions[5]['end']
            && self::currentSession($instant, $sessions) === null;
    }

    public static function slots(Borrowing $loan): array
    {
        return [
            'school_date' => $loan->school_date?->toDateString(),
            'start_session' => $loan->start_session,
            'end_session' => $loan->end_session,
            'starts_at' => $loan->starts_at,
            'due_at' => $loan->due_at,
        ];
    }

    public static function overlap(Builder $query, array $slot): Builder
    {
        $date = $slot['school_date'] ?? null;
        $start = $slot['starts_at'];
        $end = $slot['due_at'];
        $firstDay = $date ?? $start->copy()->timezone(SchoolTime::ZONE)->toDateString();
        $lastDay = $date ?? $end->copy()->subSecond()->timezone(SchoolTime::ZONE)->toDateString();
        $dayStart = SchoolTime::input($firstDay.'T00:00');
        $dayEnd = SchoolTime::input($lastDay.'T00:00')->addDay();

        return $query->where(function (Builder $matches) use ($date, $slot, $start, $end, $firstDay, $lastDay, $dayStart, $dayEnd) {
            $matches->where(function (Builder $sessions) use ($date, $slot, $firstDay, $lastDay, $start, $end) {
                $sessions->whereNotNull('school_date');
                if ($date !== null) {
                    $sessions->where('school_date', $date)->where(function (Builder $theSameDay) use ($slot, $start, $end) {
                        $theSameDay->where(fn (Builder $numbers) => $numbers->where('start_session', '<=', $slot['end_session'])
                            ->where('end_session', '>=', $slot['start_session']));
                        if ($start && $end) {
                            // A change of bell times can also create a clock-time collision across schedule versions.
                            $theSameDay->orWhere(fn (Builder $times) => $times->where('starts_at', '<', $end)->where('due_at', '>', $start));
                        }
                    });
                } else {
                    $sessions->where(function (Builder $times) use ($start, $end, $firstDay, $lastDay) {
                        $times->where(fn (Builder $known) => $known->where('starts_at', '<', $end)->where('due_at', '>', $start))
                            ->orWhere(fn (Builder $unknown) => $unknown->whereNull('due_at')->whereBetween('school_date', [$firstDay, $lastDay]));
                    });
                }
            })->orWhere(fn (Builder $legacy) => $legacy->whereNull('school_date')
                ->where('starts_at', '<', $end ?? $dayEnd)->where('due_at', '>', $start ?? $dayStart));
        });
    }

    public static function dueLabel(Borrowing $loan): string
    {
        return $loan->due_at ? SchoolTime::display($loan->due_at) : self::dateLabel($loan);
    }

    public static function startLabel(Borrowing $loan): string
    {
        return $loan->starts_at ? SchoolTime::display($loan->starts_at) : self::dateLabel($loan);
    }

    public static function dateLabel(Borrowing $loan): string
    {
        return $loan->school_date?->format('d/m/Y') ?? '—';
    }

    public static function rangeLabel(Borrowing $loan): ?string
    {
        return isset(self::LABELS[$loan->start_session], self::LABELS[$loan->end_session])
            ? self::LABELS[$loan->start_session].($loan->start_session === $loan->end_session ? '' : '–'.$loan->end_session)
            : null;
    }

    public static function notExpired(Borrowing $loan): bool
    {
        return $loan->due_at?->gte(now()) ?? ($loan->school_date?->toDateString() >= today(SchoolTime::ZONE)->toDateString());
    }

    public static function canHandover(Borrowing $loan): bool
    {
        if ($loan->starts_at && $loan->due_at) {
            return now()->betweenIncluded($loan->starts_at, $loan->due_at);
        }

        return $loan->school_date?->toDateString() === today(SchoolTime::ZONE)->toDateString();
    }

    public static function phase(Borrowing $loan, DateTimeInterface $instant): string
    {
        if (self::late($loan, $instant)) {
            return 'late';
        }
        if ($loan->starts_at && $instant < $loan->starts_at) {
            return 'not_started';
        }
        if ($loan->due_at && $instant->getTimestamp() === $loan->due_at->getTimestamp()) {
            return 'awaiting_return';
        }
        if ($loan->session_schedule && self::inBreak($instant, $loan->session_schedule)) {
            return 'school_break';
        }

        return 'ongoing';
    }

    public static function statusFor(Borrowing $loan, string $status): ?string
    {
        if (! in_array($status, ['approved', 'borrowed'], true)) {
            return null;
        }
        $phase = self::phase($loan, now());
        if ($status === 'borrowed') {
            return $phase;
        }

        return match ($phase) {
            'late', 'awaiting_return' => 'missed',
            'ongoing' => 'awaiting_handover',
            default => $phase,
        };
    }

    public static function late(Borrowing $loan, DateTimeInterface $instant): bool
    {
        return $loan->due_at ? $instant->getTimestamp() > $loan->due_at->getTimestamp()
            : ($loan->school_date !== null && CarbonImmutable::instance($instant)->timezone(SchoolTime::ZONE)->toDateString() > $loan->school_date->toDateString());
    }

    public static function dueDate(Builder $query, string $operator, string $date, string $legacyField = 'due_at'): Builder
    {
        $boundary = SchoolTime::input($date.'T00:00');
        $sqlOperator = $operator === '<=' ? '<' : $operator;
        $legacy = $operator === '<=' ? $boundary->addDay() : $boundary;
        if ($operator === '=') {
            return $query->where(fn (Builder $dates) => $dates->where('school_date', $date)
                ->orWhere(fn (Builder $days) => $days->whereNull('school_date')->where($legacyField, '>=', $boundary)->where($legacyField, '<', $boundary->addDay())));
        }

        return $query->where(fn (Builder $dates) => $dates->where('school_date', $operator, $date)
            ->orWhere(fn (Builder $days) => $days->whereNull('school_date')->where($legacyField, $sqlOperator, $legacy)));
    }

    public static function localReturnDateSql(Builder $query): string
    {
        return $query->getConnection()->getDriverName() === 'sqlite'
            ? "date(borrowing_items.returned_at, '+7 hours')"
            : 'DATE(DATE_ADD(borrowing_items.returned_at, INTERVAL 7 HOUR))';
    }
}
