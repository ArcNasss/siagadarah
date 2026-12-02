<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BloodRequestResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'blood_type' => $this->blood_type,
            'rhesus' => $this->rhesus,
            'component' => $this->component,
            'requested_units' => $this->requested_units,
            'stock_remaining' => $this->stock_remaining,
            'reserved_units' => $this->reserved_units,
            'arrived_units' => $this->arrived_units,
            'urgency' => $this->urgency,
            'hospital_name' => $this->hospital_name,
            'hospital_phone' => $this->hospital_phone,
            'hospital_location' => [
                'text' => $this->hospital_location_text,
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
            ],
            'status' => $this->status,
            'created_at' => $this->created_at,
            'nakes' => $this->whenLoaded('nakes', fn () => [
                'id' => $this->nakes->id,
                'name' => $this->nakes->name,
            ]),
            'counts' => [
                'sent' => $this->when(isset($this->sent_count), $this->sent_count),
                'opened' => $this->when(isset($this->opened_count), $this->opened_count),
                'otw' => $this->when(isset($this->otw_count), $this->otw_count),
                'arrived' => $this->when(isset($this->arrived_count), $this->arrived_count),
            ],
        ];
    }
}
