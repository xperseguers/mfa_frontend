# MFA Frontend

[![CI](https://github.com/xperseguers/mfa_frontend/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/xperseguers/mfa_frontend/actions/workflows/ci.yml)
[![Latest Stable Version](https://poser.pugx.org/causal/mfa-frontend/v/stable)](https://extensions.typo3.org/extension/mfa_frontend/)
![GitHub license](https://img.shields.io/github/license/xperseguers/mfa_frontend.svg?style=flat-square&label=License)
[![Crowdin](https://badges.crowdin.net/typo3-extension-mfafrontend/localized.svg)](https://crowdin.com/project/typo3-extension-mfafrontend)
[![Total Downloads](https://poser.pugx.org/causal/mfa-frontend/d/total)](https://packagist.org/packages/causal/mfa-frontend)

This extension adds support for Multi-Factor Authentication (MFA) to TYPO3's
Frontend.

## Current features

- Support for Google Authenticator or similar applications (TOTP).
- Login with a single form or in two steps, asking for the one-time password only
  to users having enabled MFA.
- Plugin to add/remove TOTP setup to one's profile (`fe_users`).
- Support for removing MFA protection for a given user ("administrator mode")
  as any larger TYPO3 installation will have for sure a few users who will
  lose/change their phone or access to their MFA application and will need to
  be helped by an administrator.

## License

[GNU Public License](https://opensource.org/license/gpl-3-0/)
