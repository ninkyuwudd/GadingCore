<?php

namespace App\UseCases;

use App\Constants\Status;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SlaCalculator
{
    public function workingSeconds(Carbon $start, Carbon $end, object $policy, array $holidays): int
    {
        if ($end->lte($start)) return 0;
        $start = $start->copy()->setTimezone($policy->timezone);
        $end = $end->copy()->setTimezone($policy->timezone);
        $day = $start->copy()->startOfDay(); $total = 0;
        while ($day->lte($end)) {
            if (!$day->isWeekend() && !isset($holidays[$day->toDateString()])) {
                [$sh, $sm] = array_map('intval', explode(':', $policy->work_start));
                [$eh, $em] = array_map('intval', explode(':', $policy->work_end));
                $from = $day->copy()->setTime($sh, $sm)->max($start);
                $to = $day->copy()->setTime($eh, $em)->min($end);
                if ($to->gt($from)) $total += $from->diffInSeconds($to);
            }
            $day->addDay()->startOfDay();
        }
        return $total;
    }

    public function calculate(Carbon $created, Collection $logs, Carbon $cutoff, object $policy, array $holidays): array
    {
        $logs = $logs->filter(fn ($l) => $l->timestamp && Carbon::parse($l->timestamp)->lte($cutoff))->values();
        $latest = $logs->last();
        $accepted = $logs->first(fn ($l) => (int) $l->service_status === Status::ACCEPTED && Carbon::parse($l->timestamp)->gte($created));
        $finished = $logs->first(fn ($l) => (int) $l->service_status === Status::FINISHED && $accepted && Carbon::parse($l->timestamp)->gte(Carbon::parse($accepted->timestamp)));
        $cancelled = $latest && in_array((int) $latest->service_status, [Status::CANCELED, Status::REJECTED], true);
        $result = ['response_state' => 'unknown', 'response_minutes' => null, 'resolution_state' => 'unknown', 'resolution_minutes' => null, 'paused_minutes' => 0];
        if (!$latest) return $result;
        if (!$accepted && $cancelled) return array_merge($result, ['response_state' => 'excluded', 'resolution_state' => 'excluded']);
        if (!$accepted && (int) $latest->service_status !== Status::PENDING) return $result;
        $responseEnd = $accepted ? Carbon::parse($accepted->timestamp) : $cutoff;
        $responseMinutes = $this->workingSeconds($created, $responseEnd, $policy, $holidays) / 60;
        $result['response_minutes'] = round($responseMinutes, 1);
        $result['response_state'] = $responseMinutes > $policy->response_minutes ? 'late' : ($accepted ? 'met' : 'running');
        if (!$accepted) { $result['resolution_state'] = 'not_started'; return $result; }
        if ($cancelled) { $result['resolution_state'] = 'excluded'; return $result; }
        $begin = Carbon::parse($accepted->timestamp); $end = $finished ? Carbon::parse($finished->timestamp) : $cutoff;
        $paused = 0; $pauseStart = null;
        foreach ($logs as $log) {
            $at = Carbon::parse($log->timestamp); if ($at->lt($begin) || $at->gt($end)) continue;
            if ((int) $log->service_status === Status::VALIDATING && !$pauseStart) $pauseStart = $at;
            elseif ((int) $log->service_status !== Status::VALIDATING && $pauseStart) {
                $paused += $this->workingSeconds($pauseStart, $at, $policy, $holidays); $pauseStart = null;
            }
        }
        if ($pauseStart) $paused += $this->workingSeconds($pauseStart, $end, $policy, $holidays);
        $minutes = max(0, $this->workingSeconds($begin, $end, $policy, $holidays) - $paused) / 60;
        $result['paused_minutes'] = round($paused / 60, 1); $result['resolution_minutes'] = round($minutes, 1);
        $result['resolution_state'] = $minutes > $policy->resolution_minutes ? 'late' : ($finished ? 'met' : ($pauseStart ? 'paused' : 'running'));
        return $result;
    }
}
