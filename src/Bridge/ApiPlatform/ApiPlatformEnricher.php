<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Bridge\ApiPlatform;

use ApiPlatform\Doctrine\Orm\State\Options;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use Jul6Art\DoctrineMcp\Mapping\EntityEnricherInterface;
use Jul6Art\DoctrineMcp\Mapping\EntityModel;
use Jul6Art\DoctrineMcp\Mapping\Mark;

final readonly class ApiPlatformEnricher implements EntityEnricherInterface
{
    public function __construct(
        private ResourceNameCollectionFactoryInterface $names,
        private ResourceMetadataCollectionFactoryInterface $resources,
    ) {
    }

    #[\Override]
    public function enrich(EntityModel $entity): iterable
    {
        foreach ($this->names->create() as $class) {
            foreach ($this->resources->create($class) as $resource) {
                if ($this->concerns($resource, $class, $entity)) {
                    yield from $this->marks($resource, $class, $entity);
                }
            }
        }
    }

    /**
     * A resource is the entity itself, or a class that names the entity it reads.
     */
    private function concerns(ApiResource $resource, string $class, EntityModel $entity): bool
    {
        $options = $resource->getStateOptions();

        return $class === $entity->class || ($options instanceof Options && $options->getEntityClass() === $entity->class);
    }

    /**
     * @return iterable<Mark>
     */
    private function marks(ApiResource $resource, string $class, EntityModel $entity): iterable
    {
        $routes = [];
        $filters = [];
        foreach ($resource->getOperations() ?? [] as $operation) {
            if ($operation instanceof HttpOperation) {
                $routes[] = $operation->getMethod().' '.$operation->getUriTemplate();
            }
            foreach ($operation->getParameters() ?? [] as $name => $parameter) {
                $filters[] = $name;
            }
            $filters = [...$filters, ...($operation->getFilters() ?? [])];
        }

        yield new Mark('api_resource', \sprintf(
            'Exposed by API Platform%s: %s.%s',
            $class === $entity->class ? '' : ' through '.$class,
            implode(', ', array_unique($routes)),
            [] === $filters ? '' : ' Filters: '.implode(', ', array_unique($filters)).'.',
        ));
    }
}
