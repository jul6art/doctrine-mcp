<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Integration;

final readonly class Integration
{
    /**
     * @param string|null $bundle the bundle class, which may not exist. Null when the package needs none
     */
    public function __construct(
        public string $name,
        public string $package,
        public ?string $bundle,
        public ?string $service,
        public string $adds,
        public IntegrationState $state,
    ) {
    }

    /**
     * What to do for the integration to become active, null when it is.
     */
    public function remedy(): ?string
    {
        return match ($this->state) {
            IntegrationState::Active => null,
            IntegrationState::NotInstalled => 'composer require '.$this->package.' (some packages belong in --dev)',
            IntegrationState::NotRegistered => 'Enable '.$this->bundle.'::class for this environment in config/bundles.php',
            IntegrationState::NotConfigured => 'Configure '.$this->package.' so that the service "'.$this->service.'" exists',
            IntegrationState::Disabled => 'Set doctrine_mcp.integrations.'.$this->name.' to auto',
        };
    }

    /**
     * @return array{name: string, package: string, bundle: string|null, service: string|null, adds: string, state: string}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'package' => $this->package,
            'bundle' => $this->bundle,
            'service' => $this->service,
            'adds' => $this->adds,
            'state' => $this->state->value,
        ];
    }

    /**
     * @param array{name: string, package: string, bundle: string|null, service: string|null, adds: string, state: string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['name'], $data['package'], $data['bundle'], $data['service'], $data['adds'], IntegrationState::from($data['state']));
    }
}
