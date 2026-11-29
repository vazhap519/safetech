<?php

namespace App\Domain\Leads\Data;

final readonly class LeadData
{
    public function __construct(
        public ?string $name,
        public ?string $firstName,
        public ?string $lastName,
        public ?string $company,
        public ?string $phone,
        public ?string $email,
        public ?string $address,
        public ?string $service,
        public ?string $serviceSlug,
        public ?string $projectSize,
        public ?string $propertyType,
        public array $details,
        public ?string $message,
        public string $source,
        public string $ipHash,
        public ?string $userAgent,
        public ?string $submissionKey = null,
        public ?string $submissionPayloadHash = null,
        public ?int $servicePackageId = null,
        public ?array $packageSnapshot = null,
        public ?array $calculationSnapshot = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'company' => $this->company,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'service' => $this->service,
            'service_slug' => $this->serviceSlug,
            'service_package_id' => $this->servicePackageId,
            'project_size' => $this->projectSize,
            'property_type' => $this->propertyType,
            'details' => $this->details,
            'package_snapshot' => $this->packageSnapshot,
            'calculation_snapshot' => $this->calculationSnapshot,
            'message' => $this->message,
            'source' => $this->source,
            'ip_hash' => $this->ipHash,
            'user_agent' => $this->userAgent,
            'submission_key' => $this->submissionKey,
            'submission_payload_hash' => $this->submissionPayloadHash,
            'privacy_accepted_at' => now(),
        ];
    }
}
