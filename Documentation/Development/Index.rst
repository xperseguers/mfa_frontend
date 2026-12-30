.. include:: ../Includes.rst.txt
.. _development:

Development
===========

This chapter describes some internals of the mfa_frontend extension to let you
extend it easily.


.. _development-psr14:

PSR-14 Events
-------------

.. toctree::
   :maxdepth: 1

   PSR14/CollectAllowedTablesEvent
   PSR14/DefineIssuerLayerEvent
   PSR14/ToggleTotpEvent


.. _development-twostep:

Login in two steps
------------------

These details matter if your extension takes part in the authentication while the
:ref:`login mode <usage-frontend-loginmode>` is :php:`twoStep`.


.. _development-twostep-services:

Authentication services
^^^^^^^^^^^^^^^^^^^^^^^

The authentication service of this extension has a priority of 80. For users
having enabled 2FA, it asks the other services (subtype ``authUserFE``) to verify
the password before asking for the one-time password. This means:

-  Your service needs to verify the password in :php:`authUser()`. Do not check a
   one-time password yourself in :php:`getUser()`.
-  Once the one-time password has been submitted, :php:`getUser()` of this
   extension returns the user. Your services are not asked again.
-  A service with a higher priority which returns 200 or more, typically a single
   sign-on, logs the user in without asking for a one-time password.


.. _development-twostep-events:

Events of TYPO3
^^^^^^^^^^^^^^^

As long as the one-time password is missing, the login is not successful from the
point of view of TYPO3. The following events are thus dispatched after the first
step, although nothing went wrong:

-  :php:`TYPO3\CMS\Core\Authentication\Event\LoginAttemptFailedEvent`
-  :php:`TYPO3\CMS\FrontendLogin\Event\LoginErrorOccurredEvent`

If you listen to them, e.g., to report failed logins, ignore the logins which are
still in progress:

.. code-block:: php

   use Causal\MfaFrontend\Authentication\PendingLogin;
   use TYPO3\CMS\Core\Authentication\Event\LoginAttemptFailedEvent;

   public function loginAttemptFailed(LoginAttemptFailedEvent $event): void
   {
       if (PendingLogin::find($event->getUser()) !== null) {
           // Waiting for the one-time password (or the submitted one was not valid)
           return;
       }
       // ...
   }

In addition, each step counts as an attempt for the rate limiter of TYPO3
(:php:`$GLOBALS['TYPO3_CONF_VARS']['FE']['loginRateLimit']`). It is reset by a
successful login.


.. _development-twostep-ownplugin:

Using your own login plugin
^^^^^^^^^^^^^^^^^^^^^^^^^^^

:php:`PendingLogin::find()` tells whether a one-time password is expected from the
current visitor:

.. code-block:: php

   $frontendUser = $request->getAttribute('frontend.user');
   $isCodeExpected = PendingLogin::find($frontendUser) !== null;

In that case, display a form with following fields **instead of** the username
(`user`) and the password (`pass`):

`mfa-frontend-otp`
   The one-time password.

`logintype`
   With value `login`.

`__RequestToken`
   The request token, with scope ``core/user-auth/fe``. It is created by the
   ViewHelper `f:form` with attribute `requestToken`.
