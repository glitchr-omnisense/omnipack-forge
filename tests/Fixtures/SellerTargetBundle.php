<?php

namespace Tests\Base\Forge\Fixtures;

use Base\DependencyInjection\Compiler\DiscoveryPass;
use Base\Marketplace\Model\MerchantInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * The seller bound to the application's user where DoctrineBundle is not there to read doctrine.yaml's
 * resolve_target_entities: written into the entities omnibridge/symfony discovered (DiscoveryPass::ENTITIES), after
 * the discovery and before the services read them. A test's stand-in: a Doctrine-free site has no setting of its own
 * for it yet.
 */
final class SellerTargetBundle extends Bundle implements CompilerPassInterface
{
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass($this, priority: 5);
    }

    public function process(ContainerBuilder $container): void
    {
        $entities = $container->getParameter(DiscoveryPass::ENTITIES);
        $entities['resolve_target_entities'][MerchantInterface::class] ??= 'App\\Entity\\User';
        $container->setParameter(DiscoveryPass::ENTITIES, $entities);
    }
}
