<?php

namespace Database\Seeders;

use App\Models\Barangay;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The 182 barangays of Davao City, by administrative district, from data/davao_city_barangays.json.
 *
 * Source: the barangay table of the "Districts of Davao City" Wikipedia article (182 barangays in
 * 11 districts), with spellings checked against PhilAtlas. Where the two differ, PhilAtlas is used
 * (Biao Guianga, Tungakalan, Balengaeng). Poblacion barangays are written "1-A (Poblacion)".
 *
 * Also repairs databases filled from the old list, which repeated names under several districts,
 * missed 46 barangays and included places that are not barangays:
 * - old spellings are renamed, or merged into the official barangay (their addresses and service
 *   areas are moved to it);
 * - names that are not barangays are removed when nothing uses them (kept, with a warning, if used);
 * - every barangay gets its correct district.
 * Safe to run more than once.
 */
class BarangaySeeder extends Seeder
{
    /** Old name => official name. */
    public const ALIASES = [
        'Alejandra Navarro' => 'Alejandra Navarro (Lasang)',
        'Lasang' => 'Alejandra Navarro (Lasang)',
        'Baguio' => 'Baguio Proper',
        'Tugbok' => 'Tugbok Proper',
        'Suawan' => 'Suawan (Tuli)',
        'Comunal' => 'Communal',
        'Magsaysay (Marilog)' => 'Magsaysay',
        'Bato (Toril)' => 'Bato',
        'Santo Niño (Tugbok)' => 'Santo Niño',
        'Acacia (Tugbok)' => 'Acacia',
        'Baracatan (Tugbok)' => 'Baracatan',
        'Pampanga (Tugbok)' => 'Pampanga',
        'Kap. Tomas Monteverde, Sr.' => 'Kap. Tomas Monteverde Sr.',
        'Leon Garcia, Sr.' => 'Leon Garcia Sr.',
    ];

    /** Tables whose barangay_id points at a barangay. */
    private const REFERENCES = ['resident_profiles', 'provider_profiles', 'bookings', 'provider_service_areas'];

    public static function officialList(): array
    {
        return json_decode(file_get_contents(__DIR__.'/data/davao_city_barangays.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function run(): void
    {
        $official = collect(self::officialList())->keyBy('name');

        DB::transaction(function () use ($official) {
            foreach (self::ALIASES as $oldName => $newName) {
                $old = Barangay::firstWhere('name', $oldName);
                if (! $old) {
                    continue;
                }
                $new = Barangay::firstWhere('name', $newName);
                if (! $new) {
                    $old->update(['name' => $newName, 'district' => $official[$newName]['district']]);
                } else {
                    $this->merge($old, $new);
                }
            }

            foreach ($official as $barangay) {
                Barangay::updateOrCreate(['name' => $barangay['name']], ['district' => $barangay['district']]);
            }

            Barangay::whereNotIn('name', $official->keys())->get()->each(function (Barangay $extra) {
                if ($this->isUsed($extra->id)) {
                    $this->command?->warn("Barangay \"{$extra->name}\" is not on the official list but is in use; it was kept.");
                } else {
                    $extra->delete();
                }
            });
        });
    }

    /** Moves everything that points at $old to $new, then deletes $old. */
    private function merge(Barangay $old, Barangay $new): void
    {
        // A provider serving both keeps one row.
        DB::table('provider_service_areas')
            ->where('barangay_id', $old->id)
            ->whereIn('provider_id', DB::table('provider_service_areas')->where('barangay_id', $new->id)->select('provider_id'))
            ->delete();

        foreach (self::REFERENCES as $table) {
            DB::table($table)->where('barangay_id', $old->id)->update(['barangay_id' => $new->id]);
        }

        $old->delete();
    }

    private function isUsed(int $id): bool
    {
        foreach (self::REFERENCES as $table) {
            if (DB::table($table)->where('barangay_id', $id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
