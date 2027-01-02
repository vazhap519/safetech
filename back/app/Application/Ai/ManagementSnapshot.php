<?php

namespace App\Application\Ai;

use DateTimeImmutable;
use JsonException;

final class ManagementSnapshot
{
    private const LEADS = ['ceo', 'cfo', 'coo', 'automation-security-engineer'];

    private const STATUSES = ['pending', 'queued', 'active', 'partial', 'completed', 'failed', 'cancelled', 'blocked', 'idle', 'unread', 'read', 'reserved', 'settled', 'unknown', 'overrun', 'other'];

    public static function read(): ?array
    {
        abort_unless(AgentDesk::allowed(), 403);
        $path = config('cms.management_snapshot');
        if (! is_string($path) || $path === '') {
            return null;
        }

        $invalid = ['error' => true];
        if (! str_starts_with($path, '/') || is_link($path) || ! is_file($path)) {
            return $invalid;
        }
        $raw = @file_get_contents($path, false, null, 0, 131073);
        if ($raw === false || strlen($raw) > 131072) {
            return $invalid;
        }
        try {
            $data = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $invalid;
        }

        $agents = $data['coo']['task_counts_by_agent'] ?? null;
        $flags = $data['automation-security-engineer']['original_stop_flags'] ?? null;
        $skills = $data['ceo']['specializations'] ?? null;
        $orphans = $data['ceo']['orphan_tasks'] ?? null;
        $stamp = $data['generated_at'] ?? null;
        if (($data['version'] ?? null) !== 1
            || ($data['scope'] ?? null) !== 'READ_ONLY_MANAGEMENT; NO_AI; NO_TASK_EXECUTION'
            || ($data['ceo']['registry_verified'] ?? null) !== true
            || ($data['ceo']['registered_agents'] ?? null) !== 20
            || ! is_int($skills) || $skills < 0
            || ! is_int($orphans) || $orphans < 0
            || ($data['coo']['execution_allowed_by_this_tool'] ?? null) !== false
            || ($data['cfo']['paid_ai_disabled'] ?? null) !== true
            || ! is_array($agents) || count($agents) !== 20 || array_diff(self::LEADS, array_keys($agents))
            || ! is_string($stamp) || ! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{6})?[+-]\d\d:\d\d$/D', $stamp)) {
            return $invalid;
        }
        foreach (['STOP', 'ADS_STOP', 'EMAIL_STOP', 'LOCAL_STOP'] as $flag) {
            if (($flags[$flag] ?? null) !== true) {
                return $invalid;
            }
        }
        $date = DateTimeImmutable::createFromFormat(str_contains($stamp, '.') ? 'Y-m-d\TH:i:s.uP' : DATE_ATOM, $stamp);
        if (! $date || DateTimeImmutable::getLastErrors() || $date->getTimestamp() > time()) {
            return $invalid;
        }
        foreach ($agents as $name => $counts) {
            if (! preg_match('/^[a-z0-9-]{1,100}$/D', (string) $name) || ! is_array($counts)) {
                return $invalid;
            }
            foreach ($counts as $status => $count) {
                if (! in_array($status, self::STATUSES, true) || ! is_int($count) || $count < 0) {
                    return $invalid;
                }
            }
        }

        $owners = null;
        if (array_key_exists('skill_owners', $data)) {
            $owners = $data['skill_owners'];
            if (! is_array($owners) || count($owners) !== $skills) {
                return $invalid;
            }
            foreach ($owners as $skill => $owner) {
                if (! preg_match('/^[a-zA-Z0-9_.-]{1,128}$/D', (string) $skill)
                    || ! is_string($owner) || ! isset($agents[$owner])) {
                    return $invalid;
                }
            }
            ksort($owners, SORT_NATURAL);
        }

        return [
            'owners' => $owners,
            'date' => $date->format('Y-m-d H:i:s P'),
            'agents' => $agents,
            'leads' => self::LEADS,
            'skills' => $skills,
            'orphans' => $orphans,
        ];
    }
}
