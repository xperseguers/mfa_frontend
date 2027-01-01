.. include:: ../Includes.rst.txt
.. _usage-frontend:

Management of MFA in the Frontend
=================================

This extension provides a plugin to manage the MFA settings for a logged-in
user, that is, from the website itself.


.. _usage-frontend-pluginsetup:

Plugin "Two-Factor Authentication (2FA) Setup"
----------------------------------------------

You should start by editing your Template record to include the TypoScript
template provided by this extension.


.. _usage-frontend-pluginsetup-typoscript:

TypoScript Configuration
^^^^^^^^^^^^^^^^^^^^^^^^

You can do so like that:

1. Open the Template module within the Web section.
2. Select your root page template (usually the one with the world icon).
3. Make sure you are on the "Info/Modify" view (top selector).
4. Click on the button "Edit the whole template record".
5. Switch to tab "Includes".
6. Include "MFA Frontend (mfa_frontend)" within the "Include static (from
   extensions)" section.

.. hint::

   If you already customized the look of the Frontend login plugin, you will
   probably need to adjust your own template with the one provided by this
   extension and drop the override suggested by this extension by adding this
   to your TypoScript setup:

   .. code:: typoscript

      plugin.tx_felogin_login.view.templateRootPaths.11 >

   or ensure that your own template has a higher index definition than "11".


.. _usage-frontend-pluginsetup-ce:

Insert the Plugin
^^^^^^^^^^^^^^^^^

1. Open the page where you want to insert the plugin.
2. Click the button to add a content to your page.
3. Choose "General Plugin" from the list of content elements (usually on the tab
   "Plugins").
4. Switch to the tab "Plugin" and choose "Two-Factor Authentication (2FA) Setup"
   from the list of plugins:

   .. image:: Images/insert-plugin.png
      :alt: Choosing the plugin to insert

5. Add access restrictions (typically to logged-in users only) to the plugin or
   the page itself if necessary.

Now visit that page in the Frontend and you should see the plugin:

.. image:: Images/plugin-setup.png
   :alt: Configuration plugin for an logged-in user


.. _usage-frontend-loginmode:

Login mode
^^^^^^^^^^

The setting :php:`loginMode` of the extension configuration defines when users
are asked for their one-time password:

:php:`singleForm` (default)
   The login form contains an additional field for the one-time password. As
   nobody is known yet when the form is displayed, the field is shown to
   everybody, including to users who did not enable 2FA.

:php:`twoStep`
   The login form only asks for the username and the password. If they are
   correct and if the user enabled 2FA, a second form asks for the one-time
   password. Other users are logged in right away.

To enable the login in two steps:

1. Open the module "Settings" within "Admin Tools".
2. Click the button "Configure extensions" and open "mfa_frontend".
3. Set "Login mode" to "Two steps".
4. Flush all caches.

.. note::

   The second form is displayed by the login plugin of EXT:felogin. If you wrote
   your own login plugin, you either have to stick to :php:`singleForm` or to
   display that form yourself, see :ref:`development-twostep-ownplugin`.


.. _usage-frontend-loginmode-security:

What happens between the two steps
""""""""""""""""""""""""""""""""""

-  The visitor is **not** logged in. TYPO3 only knows an anonymous session, which
   remembers for 5 minutes that the password was verified. Reloading the page,
   opening another page or another tab thus does not give any access.
-  A wrong password always leads to the usual error message, whether the user
   enabled 2FA or not.
-  The user has to start over with the username and the password after 5 minutes,
   once locked out (see :ref:`usage-frontend-lockout`) or by clicking "Log in with
   another account".
-  The choice to stay logged in and the redirect after login are kept.
-  The one-time password is only accepted when sent with the form (``POST``), not
   as a parameter of the URL.


.. _usage-frontend-loginmode-templates:

Adapting your own templates
"""""""""""""""""""""""""""

If you override the templates of EXT:felogin:

1. Hide the field for the one-time password in :file:`Login/Login.html`. The
   variable `isTwoStepLogin` is only set with login mode :php:`twoStep`, the
   template thus works with both modes:

   .. code-block:: html

      <f:if condition="!{isTwoStepLogin}">
          <f:form.textfield name="mfa-frontend-otp" ... />
      </f:if>

2. Optionally create the template :file:`Login/SecondFactor.html` next to it.
   Start with a copy of
   :file:`EXT:mfa_frontend/Resources/Private/EXT_felogin/Templates/Login/SecondFactor.html`,
   which is used if you do not provide your own.

In addition to the variables of the login form, the template
:file:`Login/SecondFactor.html` gets:

`pendingLogin.hasError`
   Whether the one-time password which has just been submitted was not valid.

`pendingLogin.permalogin`
   The choice to stay logged in (`1` or `0`), empty if the login form did not
   contain it. It has to be sent again as hidden field `permalogin`.

.. important::

   Keep the attribute `requestToken="{requestToken}"` and the hidden fields of the
   form. TYPO3 refuses a login without a valid request token.


.. _usage-frontend-lockout:

Brute-force protection
^^^^^^^^^^^^^^^^^^^^^^

Failed one-time password verifications at login are counted. After
:php:`maxFailedAttempts` consecutive failures (default: 5) the user is locked out
for :php:`lockoutDuration` minutes (default: 15): even a valid code is rejected
during that period and does not extend it. A successful login resets the
counter. Set :php:`maxFailedAttempts` to 0 to disable the lockout. Both settings
are available in the extension configuration.

A failure is only counted if the password is correct. Otherwise anybody could
lock out a user just by knowing the username.


.. _usage-frontend-session-proof:

Proof of MFA in the session
^^^^^^^^^^^^^^^^^^^^^^^^^^^

When a user logs in with a one-time password, the time of the login is stored in
the session of that user (key :php:`mfa_frontend.authenticated_at`). Extensions
such as EXT:mfa_protect use it to know that *this very session* has been
verified with MFA, rather than trusting the last time the user *ever* used a
code (which could be exploited with a stolen session).


.. _usage-frontend-one-time:

One-time use of the code
^^^^^^^^^^^^^^^^^^^^^^^^

A one-time password is accepted only once at login, and no older one afterwards
(:rfc:`6238`). A user who logs in twice within a few seconds, for instance on
two websites, needs to wait for the next code shown by the authenticator app.
