<?php

/**
 * This file is part of coisa/proxy.
 *
 * This source file is subject to the license that is bundled
 * with this source code in the file LICENSE.
 *
 * @link      https://github.com/coisa/proxy
 * @copyright Copyright (c) 2020 Felipe Sayão Lobato Abreu <github@felipeabreu.com.br>
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace CoiSA\Proxy\Test\Functional\Container;

use CoiSA\Container\Container;
use CoiSA\Proxy\Container\ConfigProvider\ProxyConfigProvider;
use CoiSA\Proxy\Container\ServiceProvider\ProxyServiceProvider;
use CoiSA\ServiceProvider\Factory\ServiceFactory;
use CoiSA\ServiceProvider\ServiceProvider;
use CoiSA\ServiceProvider\ServiceProviderAggregator;
use Interop\Container\ServiceProviderInterface;
use Laminas\ServiceManager\ServiceManager;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Container\ContainerInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;

/**
 * Class ContainerFactory.
 *
 * @package CoiSA\Proxy\Test\Functional\Container
 */
abstract class ContainerFactory
{
    /**
     * @const string
     */
    const DEFAULT_PROXY_URI = 'https://proxy.example.invalid/';

    /**
     * @return ContainerInterface
     */
    public static function createContainer(): ContainerInterface
    {
        return self::createServiceManager();
    }

    /**
     * @return Container
     */
    public static function createServiceProviderContainer(): Container
    {
        $serviceProvider = self::createServiceProvider();

        $container = new Container();
        $container->register($serviceProvider);

        return $container;
    }

    /**
     * @return ServiceManager
     */
    private static function createServiceManager(): ServiceManager
    {
        $proxyConfigProvider = new ProxyConfigProvider(self::DEFAULT_PROXY_URI);

        $config = $proxyConfigProvider();
        $config['dependencies']['services'] += self::httpServices();

        $serviceManager = new ServiceManager($config['dependencies']);
        $serviceManager->setService('config', $config);

        return $serviceManager;
    }

    /**
     * @return ServiceProviderInterface
     */
    private static function createServiceProvider(): ServiceProviderInterface
    {
        $proxyServiceProvider = new ProxyServiceProvider(self::DEFAULT_PROXY_URI);
        $httpProvider = new ServiceProvider();
        foreach (self::httpServices() as $id => $service) {
            $httpProvider->setFactory($id, new ServiceFactory($service));
        }

        $serviceProviderAggregator = new ServiceProviderAggregator();
        $serviceProviderAggregator->append($proxyServiceProvider);
        $serviceProviderAggregator->append($httpProvider);

        return $serviceProviderAggregator;
    }

    private static function httpServices(): array
    {
        $factory = new Psr17Factory();

        return [
            UriFactoryInterface::class => $factory,
            StreamFactoryInterface::class => $factory,
            ClientInterface::class => new class implements ClientInterface {
                public function sendRequest(RequestInterface $request): ResponseInterface
                {
                    return new Response(200, [], 'fixture');
                }
            },
        ];
    }
}
