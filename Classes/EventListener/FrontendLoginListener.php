<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 3
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

namespace Causal\MfaFrontend\EventListener;

use Causal\MfaFrontend\Authentication\LoginMode;
use Causal\MfaFrontend\Authentication\PendingLogin;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\CMS\FrontendLogin\Event\BeforeRedirectEvent;
use TYPO3\CMS\FrontendLogin\Event\ModifyLoginFormViewEvent;

/**
 * Lets EXT:felogin ask for the one-time password once the password has been verified.
 */
final class FrontendLoginListener
{
    /**
     * Renders template "Login/SecondFactor" instead of "Login/Login" if a one-time password is expected.
     */
    public function modifyLoginFormView(ModifyLoginFormViewEvent $event): void
    {
        if (LoginMode::current() !== LoginMode::TwoStep) {
            return;
        }

        $view = $event->getView();
        // Lets the login form hide the field for the one-time password
        $view->assign('isTwoStepLogin', true);

        $request = $event->getRequest();
        $user = $request->getAttribute('frontend.user');
        if (!$user instanceof FrontendUserAuthentication) {
            return;
        }

        if ($this->getPostedValue($request, 'mfa-frontend-cancel') !== '') {
            PendingLogin::clear($user);
        }

        $pendingLogin = PendingLogin::find($user);
        if ($pendingLogin === null || !method_exists($view, 'getRenderingContext')) {
            return;
        }

        $view->assign('pendingLogin', [
            'permalogin' => $pendingLogin->permanent === null ? '' : (string)(int)$pendingLogin->permanent,
            'hasError' => $this->getPostedValue($request, 'mfa-frontend-otp') !== ''
                && $this->getPostedValue($request, 'user') === '',
        ]);

        $renderingContext = $view->getRenderingContext();
        // Lowest priority: used if the TypoScript of this extension is not included
        // and the website does not provide its own template
        $templatePaths = $renderingContext->getTemplatePaths();
        $templatePaths->setTemplateRootPaths(array_merge(
            ['EXT:mfa_frontend/Resources/Private/EXT_felogin/Templates/'],
            $templatePaths->getTemplateRootPaths()
        ));
        $renderingContext->setControllerAction('SecondFactor');
    }

    /**
     * Prevents the redirect of a failed login (redirect mode "loginError") as the login is still in progress.
     */
    public function beforeRedirect(BeforeRedirectEvent $event): void
    {
        $user = $event->getRequest()->getAttribute('frontend.user');
        if ($user instanceof FrontendUserAuthentication && PendingLogin::find($user) !== null) {
            $event->setRedirectUrl('');
        }
    }

    private function getPostedValue(ServerRequestInterface $request, string $name): string
    {
        $parsedBody = $request->getParsedBody();
        $value = is_array($parsedBody) ? ($parsedBody[$name] ?? '') : '';

        return is_string($value) ? $value : '';
    }
}
