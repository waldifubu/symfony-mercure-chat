<?php

namespace App\EventListener;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Redirects from 127.0.0.1 to localhost locally. The Mercure cookie is only sent
 * to the hub if the app and the hub use the same host name.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 256)]
final class CanonicalLocalHostListener
{
    public function __construct(
        #[Autowire('%env(MERCURE_PUBLIC_URL)%')]
        private readonly string $hubPublicUrl,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest()
            || !$request->isMethodSafe()
            || !\in_array($request->getHost(), ['127.0.0.1', '[::1]'], true)
            || 'localhost' !== parse_url($this->hubPublicUrl, \PHP_URL_HOST)
        ) {
            return;
        }

        $port = $request->getPort();
        $target = $request->getScheme().'://localhost'.(\in_array($port, [80, 443, null], false) ? '' : ':'.$port).$request->getRequestUri();

        $event->setResponse(new RedirectResponse($target));
    }
}
