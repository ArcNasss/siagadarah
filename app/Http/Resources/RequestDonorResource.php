<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RequestDonorResource extends JsonResource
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
            'request_id' => $this->request_id,
            'status' => $this->status,
            'wave_number' => $this->wave_number,
            'distance_km' => $this->distance_km,
            'sent_at' => $this->sent_at,
            'response_deadline' => $this->response_deadline,
            'opened_at' => $this->opened_at,
            'otw_at' => $this->otw_at,
            'expires_at' => $this->expires_at,
            'arrived_at' => $this->arrived_at,
            'screening_result' => $this->screening_result,
            'screening_version' => $this->screening_version,
            'screened_at' => $this->screened_at,
            'cancelled_by' => $this->cancelled_by,
            'cancellation_reason' => $this->cancellation_reason,
            'arrival_code' => $this->when(
                $request->user()?->role === 'user'
                    && $request->user()->id === $this->donor_id
                    && $this->status === 'otw'
                    && $this->expires_at?->isFuture(),
                $this->arrival_code,
            ),
            'updated_at' => $this->updated_at,
            'request' => $this->whenLoaded(
                'bloodRequest',
                fn () => BloodRequestResource::make($this->bloodRequest),
            ),
        ];
    }
}
