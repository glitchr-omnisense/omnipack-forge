<?php

namespace Base\Forge\DependencyInjection;

use Base\Bundle\AbstractBaseExtension;
use Base\Forge\Feature;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

class ForgeExtension extends AbstractBaseExtension implements PrependExtensionInterface
{
    public function getConfiguration(array $config, ContainerBuilder $container): ForgeConfiguration
    {
        return new ForgeConfiguration();
    }

    /**
     * The entities of the features that are off (forge.features, or their package missing) left out of the entities
     * described - base.entity_folders' exclude, on either persistence: the discovery reads every file of the bundle's
     * src/Entity, and a file whose parent class is missing (a licence offer is a marketplace product) would stop it.
     */
    public function prepend(ContainerBuilder $container): void
    {
        $configured = [];
        foreach ($container->getExtensionConfig($this->getAlias()) as $config) {
            foreach ((array) ($config['features'] ?? []) as $feature => $wanted) {
                $configured[$feature] = $wanted;
            }
        }
        $src = \dirname(__DIR__);
        $off = [];
        foreach (Feature::offPaths(Feature::enabled($configured)) as $path) {
            if (str_starts_with($path, 'Entity/')) {
                $off[] = rtrim($src.'/'.$path, '/');
            }
        }
        if ([] !== $off) {
            $container->prependExtensionConfig('base', ['entity_folders' => ['exclude' => $off]]);
        }
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new ForgeConfiguration();
        $config = (new Processor())->processConfiguration($configuration, $configs);

        // The features on (Base\Forge\Feature): their packages installed, none turned off. Read by
        // services.php (what it registers), ForgeRouteLoader (the routes) and the templates
        // (forge_feature()); prepend() leaves the entities of those that are off out.
        $container->setParameter('forge.enabled_features', array_map(fn (Feature $feature) => $feature->value, Feature::enabled($config['features'] ?? [])));

        $loader = new PhpFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
        $loader->load('services.php');

        // forge.storage_dir, forge.download_ttl, forge.hourly_rate...
        $this->setConfiguration($container, $config, $configuration->getConfigTreeBuilder()->buildTree()->getName());
    }
}
