<?php

namespace Tests\Unit;

use App\Support\Calculators\CctvEngineeringCalculator;
use PHPUnit\Framework\TestCase;

class CctvEngineeringCalculatorTest extends TestCase
{
    public function test_continuous_recording_uses_actual_video_bitrate_and_decimal_tb(): void
    {
        $data = (new CctvEngineeringCalculator)->calculate([
            'days' => 14,
            'reserve_percent' => 20,
            'groups' => [[
                'count' => 6, 'megapixels' => 2,
                'fps' => 15, 'bitrate_mbps' => 2.5, 'audio_mbps' => 0,
                'mode' => 'continuous', 'camera_watts' => 8, 'power_type' => 'poe',
            ]],
        ]);

        $this->assertSame(6, $data['camera_count']);
        $this->assertEqualsWithDelta(2.268, $data['storage_raw_tb'], 0.001);
        $this->assertEqualsWithDelta(2.722, $data['storage_required_tb'], 0.002);
        $this->assertSame(4, $data['suggested_single_disk_tb']);
        $this->assertSame(48.0, $data['poe_load_watts']);
    }

    public function test_motion_duty_is_only_applied_to_disk_not_to_peak_network_or_power(): void
    {
        $base = ['days' => 10, 'reserve_percent' => 0, 'groups' => [[
            'count' => 2, 'bitrate_mbps' => 4, 'mode' => 'motion',
            'hours_per_day' => 12, 'motion_percent' => 25,
            'camera_watts' => 10, 'power_type' => 'poe',
        ]]];
        $result = (new CctvEngineeringCalculator)->calculate($base);
        $this->assertEqualsWithDelta(0.108, $result['storage_raw_tb'], 0.001);
        $this->assertSame(8.0, $result['video_peak_mbps']);
        $this->assertSame(20.0, $result['poe_load_watts']);
    }

    public function test_no_camera_results_in_no_camera_storage_or_poe_load(): void
    {
        $result = (new CctvEngineeringCalculator)->calculate(['groups' => []]);
        $this->assertSame(0, $result['camera_count']);
        $this->assertSame(0.0, $result['storage_required_tb']);
        $this->assertSame(0.0, $result['poe_load_watts']);
    }

    public function test_megapixel_input_drives_the_automatic_bitrate_estimate(): void
    {
        $result = (new CctvEngineeringCalculator)->calculate([
            'groups' => [[
                'count' => 1,
                'megapixels' => 8,
                'fps' => 15,
                'codec' => 'h265',
                'bitrate_mbps' => 0,
            ]],
        ]);

        $this->assertSame(8.0, $result['groups'][0]['megapixels']);
        $this->assertSame(7.2, $result['groups'][0]['video_mbps_each']);
        $this->assertSame('estimated', $result['groups'][0]['bitrate_source']);
    }

    public function test_legacy_width_and_height_payloads_remain_compatible(): void
    {
        $result = (new CctvEngineeringCalculator)->calculate([
            'groups' => [[
                'count' => 1,
                'width' => 2560,
                'height' => 1440,
                'fps' => 15,
                'codec' => 'h265',
                'bitrate_mbps' => 0,
            ]],
        ]);

        $this->assertSame(3.69, $result['groups'][0]['megapixels']);
        $this->assertSame(3.32, $result['groups'][0]['video_mbps_each']);
    }

    public function test_megapixel_input_is_normalized_to_an_even_option(): void
    {
        $result = (new CctvEngineeringCalculator)->calculate([
            'groups' => [[
                'count' => 1,
                'megapixels' => 3,
                'bitrate_mbps' => 1,
            ]],
        ]);

        $this->assertSame(4.0, $result['groups'][0]['megapixels']);
    }

    public function test_codec_and_fps_change_automatic_storage_estimate(): void
    {
        $calculator = new CctvEngineeringCalculator;
        $base = ['days' => 30, 'reserve_percent' => 0, 'groups' => [[
            'count' => 4, 'megapixels' => 4, 'fps' => 15,
            'bitrate_mbps' => 0, 'mode' => 'continuous',
        ]]];

        $h264 = $calculator->calculate(array_replace_recursive($base, ['groups' => [[
            'count' => 4, 'megapixels' => 4, 'fps' => 15, 'codec' => 'h264',
            'bitrate_mbps' => 0, 'mode' => 'continuous',
        ]]]));
        $h265Plus = $calculator->calculate(array_replace_recursive($base, ['groups' => [[
            'count' => 4, 'megapixels' => 4, 'fps' => 15, 'codec' => 'h265plus',
            'bitrate_mbps' => 0, 'mode' => 'continuous',
        ]]]));

        $this->assertGreaterThan($h265Plus['storage_raw_tb'], $h264['storage_raw_tb']);
        $this->assertSame(5.7, $h264['groups'][0]['video_mbps_each']);
        $this->assertSame(2.7, $h265Plus['groups'][0]['video_mbps_each']);
    }

    public function test_disk_reserve_and_usable_fraction_are_applied_after_raw_video_bytes(): void
    {
        $result = (new CctvEngineeringCalculator)->calculate([
            'days' => 10,
            'reserve_percent' => 20,
            'disk_usable_percent' => 90,
            'groups' => [[
                'count' => 1, 'bitrate_mbps' => 8, 'mode' => 'schedule',
                'hours_per_day' => 12,
            ]],
        ]);

        $this->assertEqualsWithDelta(0.432, $result['storage_raw_tb'], 0.001);
        $this->assertEqualsWithDelta(0.576, $result['storage_required_tb'], 0.001);
    }

    public function test_five_cameras_four_hours_ups_calculates_exact_criteria_and_external_battery_recommendation(): void
    {
        $result = (new CctvEngineeringCalculator)->calculate([
            'system_type' => 'ip',
            'days' => 14,
            'reserve_percent' => 20,
            'runtime_hours' => 4,
            'nvr_watts' => 25,
            'switch_watts' => 10,
            'poe_efficiency_percent' => 88,
            'groups' => [[
                'count' => 5,
                'megapixels' => 4,
                'fps' => 15,
                'codec' => 'h265',
                'bitrate_mbps' => 0,
                'mode' => 'continuous',
                'camera_watts' => 8,
                'power_type' => 'poe',
            ]],
        ]);

        // 25 + 10 + (40 / 0.88) = 80.4545 -> 80.5 W
        $this->assertEqualsWithDelta(80.5, $result['ac_load_watts'], 0.1);
        $this->assertEqualsWithDelta(100.6, $result['ups_min_output_watts'], 0.2);
        $this->assertSame(144, $result['ups_min_va']);
        $this->assertEqualsWithDelta(473.3, $result['battery_nominal_wh'], 0.3);

        $ups = $result['ups_recommendation'];
        $this->assertSame('long_runtime_external_battery', $ups['tier']);
        $this->assertTrue($ups['requires_external_battery']);
        $this->assertEqualsWithDelta(39.4, $ups['battery_ah_12v'], 0.2);
        $this->assertSame(40, $ups['battery_unit_ah']);
        $this->assertSame(1, $ups['battery_units']);
        $this->assertLessThan(1.2, $ups['internal_1000va_runtime_hours']);
        $this->assertGreaterThanOrEqual(4.0, $ups['estimated_bank_runtime_hours']);
        $this->assertStringContainsString('80.5W', $ups['why_ka']);
        $this->assertStringNotContainsString('80.4545', $ups['why_ka']);
    }

    public function test_raid_one_and_raid_five_storage_plans_calculate_exact_disks_and_bays(): void
    {
        $calculator = new CctvEngineeringCalculator;
        $base = [
            'days' => 14,
            'reserve_percent' => 20,
            'max_hdd_tb' => 8,
            'groups' => [[
                'count' => 4,
                'megapixels' => 4,
                'fps' => 15,
                'codec' => 'h265',
                'bitrate_mbps' => 0,
                'mode' => 'continuous',
            ]],
        ];

        $raid1 = $calculator->calculate(array_merge($base, ['raid' => 'raid1']));
        $this->assertSame('raid1', $raid1['storage_plan']['raid']);
        $this->assertSame(2, $raid1['storage_plan']['disk_count']);
        $this->assertSame(2, $raid1['storage_plan']['min_sata_bays']);
        $this->assertSame(4, $raid1['storage_plan']['recommended_disk_tb']);

        $raid5 = $calculator->calculate(array_merge($base, ['raid' => 'raid5']));
        $this->assertSame('raid5', $raid5['storage_plan']['raid']);
        $this->assertSame(3, $raid5['storage_plan']['disk_count']);
        $this->assertSame(3, $raid5['storage_plan']['min_sata_bays']);
        $this->assertSame(2, $raid5['storage_plan']['recommended_disk_tb']);
    }

    public function test_short_backup_runtime_recommends_compact_line_interactive_ups(): void
    {
        $result = (new CctvEngineeringCalculator)->calculate([
            'system_type' => 'analog',
            'runtime_hours' => 0.5,
            'nvr_watts' => 15,
            'switch_watts' => 0,
            'dc_psu_efficiency_percent' => 85,
            'groups' => [[
                'count' => 4,
                'megapixels' => 2,
                'fps' => 15,
                'codec' => 'h265',
                'bitrate_mbps' => 0,
                'mode' => 'continuous',
                'camera_watts' => 4.5,
                'power_type' => 'dc',
                'voltage' => 12,
            ]],
        ]);

        $this->assertSame('analog', $result['system_type']);
        $this->assertSame('compact_line_interactive', $result['ups_recommendation']['tier']);
        $this->assertFalse($result['ups_recommendation']['requires_external_battery']);
    }
}
