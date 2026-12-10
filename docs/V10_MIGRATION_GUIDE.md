# V10 Migration Guide

This guide lists the breaking changes between `workos/workos-php` 9.7.0 and 10.0.0. For each change, it shows how to update your code.

## At a Glance

- Version 10.0.0 removes `$workos->pipesProvider()`. Its two methods are now on `$workos->pipes()`, with a different parameter sequence.
- Four Directory Sync methods have new names.
- Some acronyms in generated names are now in capital letters. For example, `ConnectionType::GenericOidc` is now `ConnectionType::GenericOIDC`.
- The constructor of `AuditLogEvent` has a different parameter sequence.
- Three properties can now be `null`.
- The SDK now requires the `firebase/php-jwt` package, version 7.0.5 or later.

The JSON that the SDK sends and reads does not change. JSON property names and the values of enum cases stay the same.

## How to Upgrade

PHP has no compile step. Most of these changes cause an error only when the changed line runs. One change causes only a warning (refer to step 3).

1. Install the new version:

   ```bash
   composer require "workos/workos-php:^10.0" --with-all-dependencies
   ```

   If Composer reports a conflict for `firebase/php-jwt`, refer to section 6.

2. Search your code for each text in the first table below. Correct each result.
3. Search your code for `usesPkce`. For a read of this property, PHP gives only a warning, and the value is `null`. Refer to section 3.
4. If you use a static analysis tool such as PHPStan, run it.
5. Run your tests.

| Search for | Section |
| --- | --- |
| `pipesProvider` | 1 |
| `listDirectoryGroups`, `listDirectoryUsers`, `getDirectoryGroup`, `getDirectoryUser` | 2 |
| `Oidc`, `Mfa`, `IpAddress`, `usesPkce`, `PkceNotSupported` | 3 |
| `new AuditLogEvent(` | 4 |
| `->secret`, `->userCode`, `->occurredAt`, `AuthenticationRadarRiskDetectedDataAction` | 5 |

The second table shows the messages that PHP gives for code of 9.7.0.

| PHP message | Section |
| --- | --- |
| `Call to undefined method WorkOS\WorkOS::pipesProvider()` | 1 |
| `Argument #2 ($ownership) must be of type WorkOS\Resource\PipesOwnership, WorkOS\RequestOptions given` | 1 |
| `Call to undefined method WorkOS\Service\DirectorySync::listDirectoryGroups()` | 2 |
| `Undefined constant WorkOS\Resource\ConnectionType::GenericOidc` | 3 |
| `Warning: Undefined property: WorkOS\Resource\ConnectApplicationOAuth::$usesPkce` | 3 |
| `Unknown named parameter $usesPkce` | 3 |
| `Class "WorkOS\Resource\PkceNotSupportedOAuthErrorBody" not found` | 3 |
| `Argument #2 ($actor) must be of type WorkOS\Resource\AuditLogEventActor, DateTimeImmutable given` | 4 |
| `Class "WorkOS\Resource\AuthenticationRadarRiskDetectedDataAction" not found` | 5 |

## 1. Pipes Provider Methods

Version 9.7.0 has the accessor `$workos->pipesProvider()` and the class `WorkOS\Service\PipesProvider`. Version 10.0.0 removes them. The two methods of the class are now on `$workos->pipes()`. The method names do not change.

| Call in 9.7.0 | Call in 10.0.0 |
| --- | --- |
| `$workos->pipesProvider()->listOrganizationDataIntegrationConfigurations()` | `$workos->pipes()->listOrganizationDataIntegrationConfigurations()` |
| `$workos->pipesProvider()->updateOrganizationDataIntegrationConfiguration()` | `$workos->pipes()->updateOrganizationDataIntegrationConfiguration()` |

The sequence of the last two parameters is also different. In 9.7.0, `$options` comes before `$ownership`. In 10.0.0, `$ownership` comes before `$options`, and `$options` is the last parameter. Named arguments need no change. If you give `$options` or `$ownership` by position, use a named argument.

### Before

```php
use WorkOS\RequestOptions;

$options = new RequestOptions(timeout: 10);

$configurations = $workos->pipesProvider()->listOrganizationDataIntegrationConfigurations(
    'org_01EHZNVPK3SFK441A1RGBFSHRT',
    $options,
);

$configuration = $workos->pipesProvider()->updateOrganizationDataIntegrationConfiguration(
    organizationId: 'org_01EHZNVPK3SFK441A1RGBFSHRT',
    slug: 'github',
    enabled: true,
);
```

### After

```php
use WorkOS\RequestOptions;

$options = new RequestOptions(timeout: 10);

$configurations = $workos->pipes()->listOrganizationDataIntegrationConfigurations(
    'org_01EHZNVPK3SFK441A1RGBFSHRT',
    options: $options,
);

$configuration = $workos->pipes()->updateOrganizationDataIntegrationConfiguration(
    organizationId: 'org_01EHZNVPK3SFK441A1RGBFSHRT',
    slug: 'github',
    enabled: true,
);
```

## 2. Directory Sync

Four methods of `$workos->directorySync()` have new names. The parameters and the return types do not change.

| Method in 9.7.0 | Method in 10.0.0 |
| --- | --- |
| `listDirectoryGroups` | `listGroupsForDirectory` |
| `listDirectoryUsers` | `listUsersForDirectory` |
| `getDirectoryGroup` | `getGroupForDirectory` |
| `getDirectoryUser` | `getUserForDirectory` |

The methods `listGroups`, `listUsers`, `getGroup` and `getUser` do not change.

### Before

```php
$groups = $workos->directorySync()->listDirectoryGroups('directory_01ECAZ4NV9QMV47GW873HDCX74');
$group = $workos->directorySync()->getDirectoryGroup(
    'directory_01ECAZ4NV9QMV47GW873HDCX74',
    'directory_group_01E1JJS84MFPPQ3G655FHTKX6Z',
);
```

### After

```php
$groups = $workos->directorySync()->listGroupsForDirectory('directory_01ECAZ4NV9QMV47GW873HDCX74');
$group = $workos->directorySync()->getGroupForDirectory(
    'directory_01ECAZ4NV9QMV47GW873HDCX74',
    'directory_group_01E1JJS84MFPPQ3G655FHTKX6Z',
);
```

## 3. Acronyms in Names

In 10.0.0, four acronyms have capital letters in some generated names.

| Text in 9.7.0 | Text in 10.0.0 | Names with the change |
| --- | --- | --- |
| `Oidc` | `OIDC` | 30 enum cases |
| `Mfa` | `MFA` | 4 enum cases |
| `Ip` | `IP` | 3 enum cases |
| `Pkce` | `PKCE` | 3 properties, 1 method parameter and 1 class |

### Enum cases

The names of 37 enum cases change in nine enums. The appendix lists each one.

| Enum | Cases | Example |
| --- | --- | --- |
| `ConnectionType` | 7 | `GenericOidc` is now `GenericOIDC` |
| `ConnectionsConnectionType` | 7 | `OktaOidc` is now `OktaOIDC` |
| `ConnectionDeletedDataConnectionType` | 7 | `GoogleOidc` is now `GoogleOIDC` |
| `ProfileConnectionType` | 7 | `EntraIdOidc` is now `EntraIdOIDC` |
| `ErrorBodyCode` | 5 | `MfaChallenge` is now `MFAChallenge` |
| `CreateWebhookEndpointEvents` | 1 | `AuthenticationMfaSucceeded` is now `AuthenticationMFASucceeded` |
| `UpdateWebhookEndpointEvents` | 1 | `AuthenticationMfaSucceeded` is now `AuthenticationMFASucceeded` |
| `RadarListType` | 1 | `IpAddress` is now `IPAddress` |
| `RadarStandaloneResponseBlocklistType` | 1 | `IpAddress` is now `IPAddress` |

The names of enum cases are case-sensitive in PHP. An old name gives the error `Undefined constant`.

Before:

```php
use WorkOS\Resource\ConnectionType;

$isOidc = $connection->connectionType === ConnectionType::GenericOidc;
```

After:

```php
use WorkOS\Resource\ConnectionType;

$isOidc = $connection->connectionType === ConnectionType::GenericOIDC;
```

### The `usesPkce` property

The property `usesPkce` is now `usesPKCE` on three classes:

- `ConnectApplication`
- `ConnectApplicationOAuth`
- `CreateOAuthApplication`

Property names are case-sensitive in PHP. For a read of the old name, PHP gives the warning `Undefined property`, and the value is `null`. PHP throws no error. Thus a condition such as `if ($application->usesPkce)` is always false in 10.0.0.

Before:

```php
if ($application->usesPkce) {
    // ...
}
```

After:

```php
if ($application->usesPKCE) {
    // ...
}
```

### The `usesPkce` parameter

The parameter `$usesPkce` of `$workos->connect()->createOAuthApplication()` is now `$usesPKCE`. The constructors of the three classes above have the same change. A named argument with the old name gives the error `Unknown named parameter $usesPkce`. An argument by position needs no change.

Before:

```php
$application = $workos->connect()->createOAuthApplication(
    name: 'My Application',
    isFirstParty: true,
    usesPkce: true,
);
```

After:

```php
$application = $workos->connect()->createOAuthApplication(
    name: 'My Application',
    isFirstParty: true,
    usesPKCE: true,
);
```

### The `PkceNotSupportedOAuthErrorBody` class

The class `WorkOS\Resource\PkceNotSupportedOAuthErrorBody` is now `WorkOS\Resource\PKCENotSupportedOAuthErrorBody`. The file of the class has the new name.

On a file system that is case-sensitive, the autoloader does not find the old name. PHP then gives the error `Class "WorkOS\Resource\PkceNotSupportedOAuthErrorBody" not found`. Most Linux servers have such a file system. On a file system that is not case-sensitive, the old name continues to load. Change the name in each case.

## 4. Audit Log Events

The `occurredAt` parameter of the `AuditLogEvent` constructor is now optional. It is now the fifth parameter, after `context`. In 9.7.0, it is the second parameter.

| Version | Parameters of the constructor |
| --- | --- |
| 9.7.0 | `action`, `occurredAt`, `actor`, `targets`, `context`, `metadata`, `version` |
| 10.0.0 | `action`, `actor`, `targets`, `context`, `occurredAt`, `metadata`, `version` |

A call with named arguments needs no change. A call with arguments by position gives a `TypeError`. If you give no `occurredAt`, WorkOS uses the time at which it receives the event.

### Before

```php
use WorkOS\Resource\AuditLogEvent;

$event = new AuditLogEvent(
    'user.signed_in',
    new \DateTimeImmutable(),
    $actor,
    [$target],
    $context,
);
```

### After

```php
use WorkOS\Resource\AuditLogEvent;

$event = new AuditLogEvent(
    action: 'user.signed_in',
    occurredAt: new \DateTimeImmutable(),
    actor: $actor,
    targets: [$target],
    context: $context,
);
```

## 5. Properties With a New Type

| Property | Type in 9.7.0 | Type in 10.0.0 |
| --- | --- | --- |
| `WebhookEndpoint::$secret` | `string` | `?string` |
| `ClaimViewResponse::$userCode` | `string` | `?string` |
| `AuditLogEvent::$occurredAt` | `\DateTimeImmutable` | `?\DateTimeImmutable` |
| `AuthenticationRadarRiskDetectedData::$action` | `AuthenticationRadarRiskDetectedDataAction` | `RadarDetectionAction` |

### Properties that can be `null`

Add a check for `null` before you use the value as a string or as a date. When a `null` value goes to a `string` parameter, PHP gives a `TypeError` or a deprecation message.

For a request with a scoped API key, the API gives the secret of a webhook endpoint only in the response that creates the endpoint. In other responses, `WebhookEndpoint::$secret` is `null`.

Before:

```php
$length = strlen($endpoint->secret);
```

After:

```php
$length = $endpoint->secret === null ? 0 : strlen($endpoint->secret);
```

### The `AuthenticationRadarRiskDetectedDataAction` enum

Version 10.0.0 removes the enum `WorkOS\Resource\AuthenticationRadarRiskDetectedDataAction`. The property `AuthenticationRadarRiskDetectedData::$action` now has the type `WorkOS\Resource\RadarDetectionAction`. The new enum has the same two cases, `Signup` and `Login`, with the same values.

Before:

```php
use WorkOS\Resource\AuthenticationRadarRiskDetectedDataAction;

$isLogin = $data->action === AuthenticationRadarRiskDetectedDataAction::Login;
```

After:

```php
use WorkOS\Resource\RadarDetectionAction;

$isLogin = $data->action === RadarDetectionAction::Login;
```

## 6. Dependencies

### The `firebase/php-jwt` package

Version 10.0.0 requires `firebase/php-jwt` with the constraint `^7.0.5`. The session verifier uses this package (refer to section 7). Version 9.7.0 does not require the package.

If your application requires `firebase/php-jwt` below version 7, Composer cannot install the SDK. Composer gives this message:

```text
workos/workos-php 10.0.0 requires firebase/php-jwt ^7.0.5 -> found firebase/php-jwt[v7.0.5, ..., v7.3.0] but it conflicts with your root composer.json require (^6.0).
```

Change the requirement of your application to `^7.0.5` first. Then install the SDK.

If the lock file of your application has an earlier release of `firebase/php-jwt`, use the `--with-all-dependencies` option. With this option, Composer can also update `firebase/php-jwt`.

### The OpenSSL extension

The `composer.json` file of the SDK now has the requirement `ext-openssl`. Version 9.7.0 also uses the OpenSSL extension, but it does not declare the requirement. If the PHP runtime has no OpenSSL extension, Composer now stops the installation.

### No change

The PHP requirement (`^8.2`) and the requirements for `guzzlehttp/guzzle` and `paragonie/halite` do not change.

## 7. Session Verification

The public names, parameters and return types of `SessionManager` do not change. The three failure reasons of `authenticate()` do not change: `no_session_cookie_provided`, `invalid_session_cookie` and `invalid_jwt`.

The rules for the access token of a session are different. Version 9.7.0 accepts only the `RS256` algorithm, and it uses its own OpenSSL code. Version 10.0.0 verifies the signature with the `firebase/php-jwt` package. It accepts each algorithm that the JWKS key of the token declares, if the package can verify that algorithm.

In these conditions, 9.7.0 gives a valid session and 10.0.0 gives `invalid_jwt`:

- The JWKS key of the token has no `alg` member, or its `alg` member is different from the `alg` of the token.
- The JWKS key of the token has a `use` member that is not `sig`.
- The token has a `crit` header.
- The JWKS key is an RSA key with fewer than 2048 bits.
- The `iat` claim or the `nbf` claim of the token is not a number.

In this condition, 9.7.0 gives `invalid_jwt` and 10.0.0 gives a valid session:

- The token has a different algorithm, for example `ES256`, and its JWKS key declares that algorithm.

The JWKS requests are also different. For each client ID, tokens with an unknown `kid` start a maximum of one new JWKS request in 30 seconds. In 9.7.0, each such token starts a new request.

The API reference of WorkOS shows `alg` and `use` as required members of each JWKS key. If your tests make their own JWKS, make sure that each key has an `alg` member.

## 8. Constructors of Other Models

The constructors of six more models are different. This has an effect only if your code calls `new` on one of these classes, for example in a test.

| Class | Change to the constructor |
| --- | --- |
| `AgentBlueprint` | Three new required parameters: `permissionsEnforcement`, `allowedAuthMethods` and `scopedPermissions` |
| `AgentBlueprintsCreateRequest` | Two new optional parameters come before `permissions` |
| `AgentBlueprintsUpdateRequest` | Three new optional parameters come before `permissions` |
| `ConnectApplication`, `ConnectApplicationOAuth`, `CreateOAuthApplication` | `usesPkce` is now `usesPKCE` |

Use named arguments or the `fromArray()` method for these classes. Then a new parameter position has no effect on your code.

## 9. Items That Do Not Change

- **JSON.** The JSON property names and the values of enum cases do not change.
- **CORS origin methods.** The methods `createCorsOrigin` and `listCorsOrigins` of `$workos->userManagement()` now have the spelling `createCORSOrigin` and `listCORSOrigins`. Method names are not case-sensitive in PHP. Thus a call with the old spelling continues to work. A static analysis tool can report the old spelling.
- **Return values.** `$workos->authorization()->removeOrganizationRolePermission()` now returns a `Role`. `$workos->vault()->deleteKv()` now returns a `DeleteObjectResponse`. In 9.7.0, the two methods return nothing. A call needs no change. If a subclass overrides one of these methods with the `void` return type, change the return type.
- **Agent blueprint permissions.** The `permissions` parameter of `$workos->agents()->createBlueprint()` and `updateBlueprint()` continues to accept a list of strings.
- **Other Directory Sync methods.** `listDirectories`, `getDirectory`, `deleteDirectory`, `listGroups`, `listUsers`, `getGroup` and `getUser` do not change.

Version 10.0.0 also has two corrections for lists with more than one page:

- `iterator_to_array()` on `autoPagingIterator()` now returns the items of each page. In 9.7.0, the items of a subsequent page replaced the items of the page before it.
- A request for a subsequent page no longer sends the `before` or `after` value of the first request together with the new cursor.

## Appendix: Enum Cases

The value of each enum case does not change.

### `ConnectionType`, `ConnectionsConnectionType`, `ConnectionDeletedDataConnectionType` and `ProfileConnectionType`

Each of the four enums has these seven changes.

| Case in 9.7.0 | Case in 10.0.0 | Value |
| --- | --- | --- |
| `AdpOidc` | `AdpOIDC` | `AdpOidc` |
| `CleverOidc` | `CleverOIDC` | `CleverOIDC` |
| `EntraIdOidc` | `EntraIdOIDC` | `EntraIdOIDC` |
| `GenericOidc` | `GenericOIDC` | `GenericOIDC` |
| `GoogleOidc` | `GoogleOIDC` | `GoogleOIDC` |
| `LoginGovOidc` | `LoginGovOIDC` | `LoginGovOidc` |
| `OktaOidc` | `OktaOIDC` | `OktaOIDC` |

### `ErrorBodyCode`

| Case in 9.7.0 | Case in 10.0.0 | Value |
| --- | --- | --- |
| `BothSAMLAndOidcOptionsProvided` | `BothSAMLAndOIDCOptionsProvided` | `both_saml_and_oidc_options_provided` |
| `IpAddressRequired` | `IPAddressRequired` | `ip_address_required` |
| `MfaChallenge` | `MFAChallenge` | `mfa_challenge` |
| `MfaEnrollment` | `MFAEnrollment` | `mfa_enrollment` |
| `OidcOptionsRequired` | `OIDCOptionsRequired` | `oidc_options_required` |

### `CreateWebhookEndpointEvents` and `UpdateWebhookEndpointEvents`

Each of the two enums has this change.

| Case in 9.7.0 | Case in 10.0.0 | Value |
| --- | --- | --- |
| `AuthenticationMfaSucceeded` | `AuthenticationMFASucceeded` | `authentication.mfa_succeeded` |

### `RadarListType` and `RadarStandaloneResponseBlocklistType`

Each of the two enums has this change.

| Case in 9.7.0 | Case in 10.0.0 | Value |
| --- | --- | --- |
| `IpAddress` | `IPAddress` | `ip_address` |
