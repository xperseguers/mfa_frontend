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


.. _usage-frontend-lockout:

Brute-force protection
^^^^^^^^^^^^^^^^^^^^^^

Failed one-time password verifications at login are counted. After
:php:`maxFailedAttempts` consecutive failures (default: 5) the user is locked out
for :php:`lockoutDuration` minutes (default: 15): even a valid code is rejected
during that period and does not extend it. A successful login resets the
counter. Set :php:`maxFailedAttempts` to 0 to disable the lockout. Both settings
are available in the extension configuration.


.. _usage-frontend-session-proof:

Proof of MFA in the session
^^^^^^^^^^^^^^^^^^^^^^^^^^^

When a user logs in with a one-time password, the time of the login is stored in
the session of that user (key :php:`mfa_frontend.authenticated_at`). Extensions
such as EXT:mfa_protect use it to know that *this very session* has been
verified with MFA, rather than trusting the last time the user *ever* used a
code (which could be exploited with a stolen session).

