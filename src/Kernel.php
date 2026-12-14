<?php

declare(strict_types=1);

namespace App;

use App\Framework\ContainerFactory;
use App\Framework\ExceptionSubscriber;
use App\Framework\LocaleSubscriber;
use App\Framework\LocalizedRoutingExtension;
use App\Framework\SecurityHeadersSubscriber;
use App\Framework\RouteLoader;
use Psr\Container\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Controller\ContainerControllerResolver;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\HttpKernel\EventListener\RouterListener;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Twig\Environment;

/**
 * Minimal application kernel.
 *
 * Wires a Symfony HttpKernel on top of:
 *  - symfony/routing      (URL -> controller mapping)
 *  - symfony/http-kernel  (controller resolution, argument resolution, events)
 *  - symfony/dependency-injection (service container)
 *  - twig/twig            (templating, via TwigBridge)
 */
final class Kernel implements HttpKernelInterface, TerminableInterface
{
    private ContainerInterface $container;
    private HttpKernel $httpKernel;

    public function __construct(
        private readonly string $environment = 'prod',
        private readonly bool $debug = false,
    ) {
        $this->container = ContainerFactory::create(
            projectDir: dirname(__DIR__),
            environment: $this->environment,
            debug: $this->debug,
        );

        $routes = RouteLoader::load();
        $context = $this->service('router.request_context', RequestContext::class);
        $matcher = new UrlMatcher($routes, $context);

        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new RouterListener($matcher, new \Symfony\Component\HttpFoundation\RequestStack()));
        $dispatcher->addSubscriber(new LocaleSubscriber(
            $this->service('translator', LocaleAwareInterface::class),
            $this->service('twig', Environment::class),
            $context,
            $this->service('twig.extension.localized_routing', LocalizedRoutingExtension::class),
        ));
        $dispatcher->addSubscriber(new SecurityHeadersSubscriber());
        $dispatcher->addSubscriber(new ExceptionSubscriber(
            $this->service('twig', Environment::class),
            $this->debug,
        ));

        $controllerResolver = new ContainerControllerResolver($this->container);
        $argumentResolver = new ArgumentResolver();

        $this->httpKernel = new HttpKernel(
            $dispatcher,
            $controllerResolver,
            new \Symfony\Component\HttpFoundation\RequestStack(),
            $argumentResolver,
        );
    }

    public function handle(
        Request $request,
        int $type = self::MAIN_REQUEST,
        bool $catch = true,
    ): Response {
        return $this->httpKernel->handle($request, $type, $catch);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->httpKernel->terminate($request, $response);
    }

    public function getContainer(): ContainerInterface
    {
        return $this->container;
    }

    /**
     * Fetches a service and verifies it is of the expected type.
     *
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    private function service(string $id, string $type): object
    {
        $service = $this->container->get($id);

        if (!$service instanceof $type) {
            throw new \LogicException(sprintf('Service "%s" must be an instance of %s.', $id, $type));
        }

        return $service;
    }
}
