<?php

namespace App\Http\Resources;

use App\Enums\AgreementStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AgreementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'title' => $this->title,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'version' => $this->version,
            'allowed_transitions' => array_values(array_map(fn ($status): array => ['value' => $status->value, 'label' => $status->label()], array_filter($this->status->allowedTransitions(), function ($target) use ($request): bool {
                $user = $request->user();

                return $user->isAdmin() || match ($this->status) {
                    AgreementStatus::Draft => $user->isGestor(),
                    AgreementStatus::Review => $user->isRevisor(),
                    AgreementStatus::Approved => $target === AgreementStatus::Signed ? $user->isGestor() : $user->isRevisor(),
                    default => false,
                };
            }))),
            'unit' => [
                'id' => $this->unit->id,
                'name' => $this->unit->name,
                'code' => $this->unit->code,
            ],
            'type' => [
                'id' => $this->type->id,
                'name' => $this->type->name,
                'category' => $this->type->category,
            ],
            'expires_at' => $this->expires_at?->format('Y-m-d'),
            'object' => $this->object,
            'scope' => $this->scope,
            'notes' => $this->notes,
            'signed_at' => $this->signed_at?->format('Y-m-d'),
            'started_at' => $this->started_at?->format('Y-m-d'),
            'notice_at' => $this->notice_at?->format('Y-m-d'),
            'ended_at' => $this->ended_at?->format('Y-m-d'),
            'awaiting_completion' => $this->status === AgreementStatus::Signed && $this->expires_at !== null && $this->expires_at->format('Y-m-d') < CarbonImmutable::today('America/Argentina/Buenos_Aires')->toDateString(),
            'parties_count' => $this->whenCounted('parties'),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
