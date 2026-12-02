<?php

namespace App\Services;

use App\Models\Hospital;
use App\Models\HospitalStaff;
use App\Models\User;

class NakesHospitalAssignmentService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function assign(User $nakes, array $data): HospitalStaff
    {
        if (isset($data['hospital_id'])) {
            $hospital = Hospital::query()
                ->whereKey($data['hospital_id'])
                ->where('verification_status', 'approved')
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();
        } else {
            $details = $data['hospital'];
            $hospital = Hospital::query()
                ->where('created_by', $nakes->id)
                ->where('name', $details['name'])
                ->where('verification_status', 'pending')
                ->first();

            if ($hospital) {
                $hospital->update($details);
            } else {
                $hospital = Hospital::query()->create([
                    ...$details,
                    'created_by' => $nakes->id,
                    'is_active' => false,
                    'verification_status' => 'pending',
                ]);
            }
        }

        return HospitalStaff::query()->updateOrCreate(
            ['user_id' => $nakes->id],
            [
                'hospital_id' => $hospital->id,
                'position' => $data['position'] ?? 'Petugas',
            ],
        );
    }
}
