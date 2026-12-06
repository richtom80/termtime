<?php

namespace App\Services;

use App\Models\User;
use App\Support\Billing;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * Per person, project and day totals: recorded (time_segments, split at the OWNER's local midnight)
 * plus the ledger (time_entries by work_date) = real; billable is real rounded up to the person's block.
 * Days are calendar dates in each owner's own timezone (invalid timezone => UTC).
 */
class DailyTotals
{
    /**
     * @param  string  $fromDate  inclusive Y-m-d
     * @param  string  $toDate  inclusive Y-m-d
     * @param  Closure|null  $scope  receives an Illuminate\Database\Query\Builder over a table that has
     *                               unqualified user_id and project_id columns (applied to segments and entries)
     * @return list<array{user_id:int, project_id:?int, date:string, recorded:int, ledger:int, real:int, billable:int, adjusted:bool}>
     */
    public static function compute(string $fromDate, string $toDate, ?Closure $scope = null): array
    {
        return self::build($fromDate, $toDate, $scope, false);
    }

    /** The real seconds (recorded + ledger, may be zero or negative) for one person, project and day. */
    public static function realSeconds(int $userId, int $projectId, string $date): int
    {
        $rows = self::build($date, $date, fn ($q) => $q->where('user_id', $userId)->where('project_id', $projectId), true);

        return array_sum(array_column($rows, 'real'));
    }

    private static function build(string $fromDate, string $toDate, ?Closure $scope, bool $keepNonPositive): array
    {
        $cells = []; // "user|project|date" => [user, project, date, recorded, ledger, adjusted]

        // Widest possible UTC window for local days in any timezone (offsets are within +/-14h).
        $from = CarbonImmutable::parse($fromDate, 'UTC')->subDays(2);
        $to = CarbonImmutable::parse($toDate, 'UTC')->addDays(3);

        $segments = DB::table('time_segments')
            ->where('started_at', '<', $to->format('Y-m-d H:i:s'))
            ->where('ended_at', '>', $from->format('Y-m-d H:i:s'));
        $entries = DB::table('time_entries')->whereBetween('work_date', [$fromDate, $toDate]);
        if ($scope) {
            $scope($segments);
            $scope($entries);
        }
        $segments = $segments->get(['user_id', 'project_id', 'started_at', 'ended_at']);
        $entries = $entries->get(['user_id', 'project_id', 'work_date', 'minutes']);

        $userIds = $segments->pluck('user_id')->merge($entries->pluck('user_id'))->unique()->values();
        $users = User::whereIn('id', $userIds)->get()->keyBy('id');
        $zones = $users->map(fn (User $u) => self::zone($u->timezone));
        $blocks = $users->map(fn (User $u) => Billing::blockMinutesFor($u));

        $add = function (int $user, ?int $project, string $date, int $recorded, int $ledger) use (&$cells, $fromDate, $toDate) {
            if ($date < $fromDate || $date > $toDate) {
                return;
            }
            $key = "$user|$project|$date";
            $cells[$key] ??= ['user_id' => $user, 'project_id' => $project, 'date' => $date, 'recorded' => 0, 'ledger' => 0, 'adjusted' => false];
            $cells[$key]['recorded'] += $recorded;
            $cells[$key]['ledger'] += $ledger;
            $cells[$key]['adjusted'] = $cells[$key]['adjusted'] || $ledger !== 0;
        };

        foreach ($segments as $s) {
            $tz = $zones[$s->user_id];
            $cursor = CarbonImmutable::parse($s->started_at, 'UTC')->setTimezone($tz);
            $end = CarbonImmutable::parse($s->ended_at, 'UTC')->setTimezone($tz);
            while ($cursor < $end) {
                $midnight = $cursor->startOfDay()->addDay();
                $stop = $end < $midnight ? $end : $midnight;
                $add((int) $s->user_id, $s->project_id === null ? null : (int) $s->project_id, $cursor->format('Y-m-d'),
                    $stop->getTimestamp() - $cursor->getTimestamp(), 0);
                $cursor = $stop;
            }
        }
        foreach ($entries as $e) {
            $date = substr((string) $e->work_date, 0, 10);
            $add((int) $e->user_id, (int) $e->project_id, $date, 0, (int) $e->minutes * 60);
        }

        $out = [];
        foreach ($cells as $c) {
            $real = $c['recorded'] + $c['ledger'];
            if ($real <= 0 && ! $keepNonPositive) {
                continue;
            }
            $c['real'] = $real;
            $c['billable'] = $c['project_id'] === null ? $real : Billing::billable($real, $blocks[$c['user_id']]);
            $out[] = $c;
        }
        usort($out, fn ($a, $b) => [$a['date'], $a['user_id'], $a['project_id'] ?? 0] <=> [$b['date'], $b['user_id'], $b['project_id'] ?? 0]);

        return $out;
    }

    private static function zone(?string $tz): DateTimeZone
    {
        return new DateTimeZone($tz && in_array($tz, DateTimeZone::listIdentifiers(), true) ? $tz : 'UTC');
    }
}
