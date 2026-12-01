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
            'sent_at' => $this->sent_at,
            'opened_at' => $this->opened_at,
            'otw_at' => $this->otw_at,
            'expires_at' => $this->expires_at,
            'arrived_at' => $this->arrived_at,
            'request' => $this->whenLoaded(
                'bloodRequest',
                fn () => BloodRequestResource::make($this->bloodRequest),
            ),
        ];
    }
}
