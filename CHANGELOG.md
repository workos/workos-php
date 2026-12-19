# Changelog

## [10.1.0](https://github.com/workos/workos-php/compare/v10.0.0...v10.1.0) (2026-12-19)

### Miscellaneous Chores

* **deps:** update github-actions versions ([#485](https://github.com/workos/workos-php/issues/485)) ([6e889fb](https://github.com/workos/workos-php/commit/6e889fb643962e2bd67ab916abc58f0185241db8))

* [#489](https://github.com/workos/workos-php/pull/489) feat(generated)!: regenerate from spec (16 changes)

  **Features**
  * **[directory_sync](https://workos.com/docs/reference/directory-sync)**:
    * Added `authentik scim v2.0` to `DirectoryType`
  * **[multi_factor_auth](https://workos.com/docs/reference/authkit/mfa)**:
    * Added `last_verified_at` to MFA models
  * **[organizations](https://workos.com/docs/reference/organization)**:
    * Added `organization_id` to `OrganizationAuthorizedConnectApplicationListData`
    * Added enum `IssuerTrustsCreateRequestType`
    * Added `not_openai_issuer` to `ErrorBodyCode`
  * **[events](https://workos.com/docs/reference/events)**:
    * Added enum `IssuerTrustType`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added enum `ConnectedAccountStateReason`
    * Added enum `DataIntegrationsListResponseDataConnectedAccountStateReason`
  * **[sso](https://workos.com/docs/reference/sso)**:
    * Added `KeycloakOIDC` to `ConnectionType`
    * Added `KeycloakOIDC` to `ProfileConnectionType`
    * Added `KeycloakOIDC` to `ConnectionsConnectionType`
    * Added `AuthentikOIDC` to `ConnectionType`
    * Added `AuthentikOIDC` to `ProfileConnectionType`
    * Added `AuthentikOIDC` to `ConnectionsConnectionType`
    * Added `AuthentikSAML` to `ConnectionType`
    * Added `AuthentikSAML` to `ProfileConnectionType`
    * Added `AuthentikSAML` to `ConnectionsConnectionType`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Added `organization_id` to `AuthorizedConnectApplicationListData`
    * Added parameter `UserManagementUsersAuthorizedApplications.list.organization_id`
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Added `authentication_factor.created` to `CreateWebhookEndpointEvents`
    * Added `authentication_factor.deleted` to `CreateWebhookEndpointEvents`
    * Added `authentication_factor.verified` to `CreateWebhookEndpointEvents`
    * Added `authentication_factor.created` to `UpdateWebhookEndpointEvents`
    * Added `authentication_factor.deleted` to `UpdateWebhookEndpointEvents`
    * Added `authentication_factor.verified` to `UpdateWebhookEndpointEvents`

  **Fixes**
  * **[events](https://workos.com/docs/reference/events)**:
    * Updated model `EventSchema`
    * Changed the type of `IssuerTrust.type`
  * **[organizations](https://workos.com/docs/reference/organization)**:
    * Changed the type of `IssuerTrustsCreateRequest.type`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Changed the type of `ConnectedAccount.state_reason`
    * Changed the type of `DataIntegrationsListResponseDataConnectedAccount.state_reason`
    * Updated endpoint `GET /organizations/{organization_id}/connected_accounts/{slug}`
    * Updated endpoint `POST /organizations/{organization_id}/connected_accounts/{slug}`
    * Updated endpoint `PUT /organizations/{organization_id}/connected_accounts/{slug}`
    * Updated endpoint `DELETE /organizations/{organization_id}/connected_accounts/{slug}`
    * Updated endpoint `GET /organizations/{organization_id}/data_providers`
  * **[vault](https://workos.com/docs/reference/vault)**:
    * Updated the documentation of endpoint `POST /vault/v1/keys/data-key`
    * Updated the documentation of endpoint `POST /vault/v1/keys/decrypt`
    * Updated the documentation of endpoint `POST /vault/v1/keys/rekey`

## [10.0.0](https://github.com/workos/workos-php/compare/v9.7.0...v10.0.0) (2026-12-10)

### ⚠ BREAKING CHANGES

* The [v10 migration guide](https://github.com/workos/workos-php/blob/main/docs/V10_MIGRATION_GUIDE.md) shows how to update your code for each breaking change in 10.0.0. `$workos->pipesProvider()` is now `$workos->pipes()`, and four Directory Sync methods have new names. Some acronyms now have capital letters: `Oidc` is `OIDC`, `Mfa` is `MFA`, `Ip` is `IP` and `Pkce` is `PKCE`. This renames 37 enum cases, 3 properties, 1 parameter and 1 class. PHP reports most of the changes as an error when the changed line runs. It gives only a warning for a read of the old `usesPkce` property. ([#484](https://github.com/workos/workos-php/issues/484))
* **generated:** Nine enum cases have new names. `Oidc` is now `OIDC` in seven cases of `ProfileConnectionType`, for example `GenericOIDC`. `UpdateWebhookEndpointEvents::AuthenticationMfaSucceeded` is now `AuthenticationMFASucceeded`, and `RadarStandaloneResponseBlocklistType::IpAddress` is now `IPAddress`. No method or model of the SDK uses these three enums.
* **session:** The session verifier now uses the `firebase/php-jwt` package, and the SDK requires it with the constraint `^7.0.5`. The verifier accepts each algorithm that the JWKS key of the token declares, and not only `RS256`. It now gives `invalid_jwt` if the JWKS key has no `alg` member or is an RSA key with fewer than 2048 bits. No public name, parameter or return type changes. ([#476](https://github.com/workos/workos-php/issues/476))

### Features

* **session:** accept each JWT algorithm that the JWKS key can verify ([#476](https://github.com/workos/workos-php/issues/476)) ([dbaafd7](https://github.com/workos/workos-php/commit/dbaafd72a5e0b71e64240c35ac9abfc60b4c3796))
* **workload-identity:** Add workload identity federation ([#470](https://github.com/workos/workos-php/issues/470)) ([0603e60](https://github.com/workos/workos-php/commit/0603e60b264551eab71b5ebea1b889e1db91951f))


### Bug Fixes

* **generated:** Correct acronym case in three enums ([083ba37](https://github.com/workos/workos-php/commit/083ba37b46c07e98024b12d1aaa24fd5933763c8))
* **http:** cap Retry-After sleep at 60 seconds ([#477](https://github.com/workos/workos-php/issues/477)) ([bbf3914](https://github.com/workos/workos-php/commit/bbf39140c3b39236c66e520615b125d9370300dd))
* **pagination:** keep items from every page in iterator_to_array ([#472](https://github.com/workos/workos-php/issues/472)) ([86eda32](https://github.com/workos/workos-php/commit/86eda3270aae49300ae120488f0238ce208e7e32))
* **pagination:** replace the starting cursor on subsequent pages ([#473](https://github.com/workos/workos-php/issues/473)) ([2d5381e](https://github.com/workos/workos-php/commit/2d5381e5ea551362b92fc5bf672b903dd9c7b865))
* **session:** accept ES256 access tokens and ignore unknown JWKS keys ([#475](https://github.com/workos/workos-php/issues/475)) ([53ba47d](https://github.com/workos/workos-php/commit/53ba47d12216b5dccd6e7a98984ea1c9e26d1eb0))


### Miscellaneous Chores

* **deps:** update github-actions versions ([#468](https://github.com/workos/workos-php/issues/468)) ([02cfae4](https://github.com/workos/workos-php/commit/02cfae4caddbcdb882d913568c187d62d71c0514))


### Documentation

* Add the v10 migration guide and correct the 10.0.0 release notes ([#484](https://github.com/workos/workos-php/issues/484)) ([c6a2803](https://github.com/workos/workos-php/commit/c6a2803a4b8203c24ce187692550055bdc949324))

* [#471](https://github.com/workos/workos-php/pull/471) feat(generated)!: regenerate from spec (4 changes)

  **⚠️ Breaking**

  The [v10 migration guide](https://github.com/workos/workos-php/blob/main/docs/V10_MIGRATION_GUIDE.md) shows how to update your code for each change.

  * **[directory_sync](https://workos.com/docs/reference/directory-sync)**:
    * Renamed `DirectorySync::listDirectoryGroups` to `listGroupsForDirectory`, and `listDirectoryUsers` to `listUsersForDirectory`
    * Renamed `DirectorySync::getDirectoryGroup` to `getGroupForDirectory`, and `getDirectoryUser` to `getUserForDirectory`
  * **[audit_logs](https://workos.com/docs/reference/audit-logs)**:
    * Changed the type of `AuditLogEvent::$occurredAt` from `\DateTimeImmutable` to `?\DateTimeImmutable`, and moved it after `context` in the constructor
  * **[radar](https://workos.com/docs/reference/radar)**:
    * Removed enum `AuthenticationRadarRiskDetectedDataAction`: the type of `AuthenticationRadarRiskDetectedData::$action` is now `RadarDetectionAction`
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Added the required parameter `scopedPermissions` to the `AgentBlueprint` constructor

  **Features**
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Added model `AgentBlueprintScopedPermission`
    * Added model `AgentBlueprintsCreateRequestPermission`
    * Added model `AgentBlueprintsUpdateRequestPermission`
    * Added `scoped_permissions` to `AgentBlueprint`
    * Changed access for `AgentBlueprint.permissions`
    * Changed access for `AgentBlueprintsCreateRequest.permissions`
    * Changed access for `AgentBlueprintsUpdateRequest.permissions`
    * Added enum `AgentBlueprintScopedPermissionInstanceTypes`
    * Added enum `AgentBlueprintsCreateRequestPermissionInstanceTypes`
    * Added enum `AgentBlueprintsUpdateRequestPermissionInstanceTypes`
  * **[audit_logs](https://workos.com/docs/reference/audit-logs)**:
    * Made `AuditLogEvent.occurred_at` optional
  * **[authorization](https://workos.com/docs/reference/fga)**:
    * Added model `PatchRoleAssignmentEntry`
    * Added model `PatchRoleAssignments`
    * Added model `RoleAssignmentUpdateOverlapErrorBody`
    * Added endpoint `PATCH /authorization/organization_memberships/{organization_membership_id}/role_assignments`
  * **[organization_membership](https://workos.com/docs/reference/authkit/organization-membership)**:
    * Added model `EntityNotFoundErrorBodyWithIdsList`
    * Added model `EntityNotFoundErrorBodyWithEntityId`
  * **[organizations](https://workos.com/docs/reference/organization)**:
    * Added model `IssuerTrustsCreateRequest`
    * Added model `IssuerTrustsUpdateRequest`
    * Added `invalid_issuer_metadata` to `ErrorBodyCode`
    * Added `invalid_issuer_url` to `ErrorBodyCode`
    * Added `issuer_already_trusted` to `ErrorBodyCode`
    * Added `not_claude_issuer` to `ErrorBodyCode`
    * Added `organization_already_has_trust` to `ErrorBodyCode`
    * Added `organization_has_idp_managed_ema` to `ErrorBodyCode`
    * Added `organization_without_verified_domain` to `ErrorBodyCode`
    * Added endpoint `POST /organizations/{organization_id}/issuer_trusts`
    * Added endpoint `PATCH /organizations/{organization_id}/issuer_trusts/{id}`
    * Added endpoint `DELETE /organizations/{organization_id}/issuer_trusts/{id}`
    * Added model `IssuerTrustList`
    * Added model `IssuerTrustListListMetadata`
    * Added service `OrganizationsIssuerTrusts`
  * **[events](https://workos.com/docs/reference/events)**:
    * Added model `IssuerTrust`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added `radar_sms_challenge` to `ErrorBodyCode`
    * Added `entities_not_found` to `ErrorBodyCode`
    * Added `discovery_endpoint_tenant_not_allowed` to `ErrorBodyCode`
    * Added `cannot_remove_group_sourced_role` to `ErrorBodyCode`
    * Added `role_assignment_update_overlap` to `ErrorBodyCode`
  * **[radar](https://workos.com/docs/reference/radar)**:
    * Added model `RadarDetectionList`
    * Added model `RadarDetectionAllowedBy`
    * Added model `RadarDetectionEvidence`
    * Added model `RadarDetection`
    * Added model `RadarDetectionLocation`
    * Added enum `RadarDetectionListType`
    * Added enum `RadarDetectionListAction`
    * Added enum `RadarDetectionControl`
    * Added enum `RadarDetectionVerdict`
    * Added enum `RadarDetectionChallengeType`
    * Added enum `RadarDetectionAction`
    * Added enum `RadarDetectionAuthMethod`
    * Added endpoint `GET /radar/detections/{id}`
    * Added model `RadarSmsChallengeErrorBody`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Added endpoint `DELETE /user_management/cors_origins/{id}`
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Added `connection.saml_certificate_replaced` to `CreateWebhookEndpointEvents`
    * Added `connection.saml_certificate_replaced` to `UpdateWebhookEndpointEvents`
    * Added `issuer_trust.created` to `CreateWebhookEndpointEvents`
    * Added `issuer_trust.deleted` to `CreateWebhookEndpointEvents`
    * Added `issuer_trust.updated` to `CreateWebhookEndpointEvents`
    * Added `issuer_trust.created` to `UpdateWebhookEndpointEvents`
    * Added `issuer_trust.deleted` to `UpdateWebhookEndpointEvents`
    * Added `issuer_trust.updated` to `UpdateWebhookEndpointEvents`
    * Added endpoint `GET /webhook_endpoints/{id}`
    * Added `application.token_exchange_failed` to `CreateWebhookEndpointEvents`
    * Added `application.token_exchange_succeeded` to `CreateWebhookEndpointEvents`
    * Added `application.token_exchange_failed` to `UpdateWebhookEndpointEvents`
    * Added `application.token_exchange_succeeded` to `UpdateWebhookEndpointEvents`

  **Fixes**
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Changed the type of `AgentBlueprintsCreateRequest.permissions`
    * Changed the type of `AgentBlueprintsUpdateRequest.permissions`
  * **[events](https://workos.com/docs/reference/events)**:
    * Updated model `EventSchema`
  * **[organization_membership](https://workos.com/docs/reference/authkit/organization-membership)**:
    * Changed errors for endpoint `POST /user_management/organization_memberships`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Changed errors for endpoint `POST /user_management/authenticate`
    * Changed errors for endpoint `POST /user_management/users`

* [#474](https://github.com/workos/workos-php/pull/474) feat(generated): regenerate from spec (6 changes)

  **Features**
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Added endpoint `GET /agents/registrations`
  * **[organization_membership](https://workos.com/docs/reference/authkit/organization-membership)**:
    * Added model `InvalidOrganizationMembershipErrorBody`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Added `organization_id` to `UserManagementLoginRequest`
    * Added endpoint `GET /user_management/users/identities/{provider}/{idp_id}`
  * **[organizations](https://workos.com/docs/reference/organization)**:
    * Added `invalid_organization_membership` to `ErrorBodyCode`
    * Added `radar_email_challenge` to `ErrorBodyCode`
  * **[radar](https://workos.com/docs/reference/radar)**:
    * Added model `RadarEmailChallengeErrorBody`

  **Fixes**
  * **[connect](https://workos.com/docs/reference/workos-connect/standalone)**:
    * Changed errors for endpoint `POST /authkit/oauth2/complete`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Changed errors for endpoint `POST /user_management/authenticate`

* [#478](https://github.com/workos/workos-php/pull/478) feat(generated)!: regenerate from spec (16 changes)

  **⚠️ Breaking**

  The [v10 migration guide](https://github.com/workos/workos-php/blob/main/docs/V10_MIGRATION_GUIDE.md) shows how to update your code for each change.

  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Removed the accessor `$workos->pipesProvider()` and the class `PipesProvider`
    * Moved its two methods to `$workos->pipes()`: in their parameter lists, `$ownership` now comes before `$options`
  * **names**:
    * Changed `Oidc` to `OIDC`, `Mfa` to `MFA` and `Ip` to `IP` in the names of 28 enum cases of `ConnectionType`, `ConnectionsConnectionType`, `ConnectionDeletedDataConnectionType`, `ErrorBodyCode`, `CreateWebhookEndpointEvents` and `RadarListType`
    * Renamed class `PkceNotSupportedOAuthErrorBody` to `PKCENotSupportedOAuthErrorBody`
  * **[connect](https://workos.com/docs/reference/workos-connect/standalone)**:
    * Renamed the property `usesPkce` to `usesPKCE` on `ConnectApplication`, `ConnectApplicationOAuth` and `CreateOAuthApplication`: a read of the old name gives a warning and the value `null`
    * Renamed the parameter `$usesPkce` of `Connect::createOAuthApplication` to `$usesPKCE`
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Changed the type of `ClaimViewResponse::$userCode` from `string` to `?string`
    * Added the required parameters `permissionsEnforcement` and `allowedAuthMethods` to the `AgentBlueprint` constructor

  **Features**
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Added model `ClaimViewResponseAgentClient`
    * Added model `ClaimViewResponseResource`
    * Added model `ClaimViewResponseAgentProfile`
    * Added `agent_client` to `ClaimViewResponse`
    * Added `resource` to `ClaimViewResponse`
    * Added `organization` to `ClaimViewResponse`
    * Added `agent_profiles` to `ClaimViewResponse`
    * Added enum `ClaimViewResponseAgentProfilePermissionsEnforcement`
    * Added `allowed_auth_methods` to `AgentBlueprint`
    * Added `allowed_auth_methods` to `AgentBlueprintsCreateRequest`
    * Added `allowed_auth_methods` to `AgentBlueprintsUpdateRequest`
    * Added `revoke_existing_grants` to `AgentBlueprintsUpdateRequest`
    * Added enum `AgentBlueprintAllowedAuthMethods`
    * Added enum `AgentBlueprintsCreateRequestAllowedAuthMethods`
    * Added enum `AgentBlueprintsUpdateRequestAllowedAuthMethods`
    * Changed access for `AgentBlueprintsCreateRequestPermission.instance_types`
    * Changed access for `AgentBlueprintsCreateRequestInvocableAs.instance_types`
    * Changed access for `AgentBlueprintsUpdateRequestPermission.instance_types`
    * Changed access for `AgentBlueprintsUpdateRequestInvocableAs.instance_types`
    * Added `anonymous` to `AgentInstanceType`
    * Added `anonymous` to `AgentBlueprintScopedPermissionInstanceTypes`
    * Added `anonymous` to `AgentBlueprintInvocableAsInstanceTypes`
    * Added `anonymous` to `AgentBlueprintsCreateRequestPermissionInstanceTypes`
    * Added `anonymous` to `AgentBlueprintsCreateRequestInvocableAsInstanceTypes`
    * Added `anonymous` to `AgentBlueprintsUpdateRequestPermissionInstanceTypes`
    * Added `anonymous` to `AgentBlueprintsUpdateRequestInvocableAsInstanceTypes`
    * Added `permissions_enforcement` to `AgentBlueprint`
    * Added `permissions_enforcement` to `AgentBlueprintsCreateRequest`
    * Added `permissions_enforcement` to `AgentBlueprintsUpdateRequest`
    * Added enum `AgentBlueprintPermissionsEnforcement`
    * Added enum `AgentBlueprintsCreateRequestPermissionsEnforcement`
    * Added enum `AgentBlueprintsUpdateRequestPermissionsEnforcement`
    * Added `application_grant_id` to `AgentTokenValidation`
  * **[organizations](https://workos.com/docs/reference/organization)**:
    * Added endpoint `GET /organizations/{organizationId}/data_integration_configurations`
    * Added endpoint `PUT /organizations/{organizationId}/data_integration_configurations/{slug}`
    * Added `auth_method_not_allowed` to `ErrorBodyCode`
    * Added `grant_revoked` to `ErrorBodyCode`
    * Added `protected_resource_in_use` to `ErrorBodyCode`
    * Added `duplicate_logout_uri` to `ErrorBodyCode`
    * Added `invalid_logout_uri` to `ErrorBodyCode`
    * Added `invalid_wildcard_logout_uri` to `ErrorBodyCode`
    * Added `default_redirect_uri_required` to `ErrorBodyCode`
    * Added `wildcard_default_redirect_uri_not_allowed` to `ErrorBodyCode`
  * **data_integrations**:
    * Added service `DataIntegrations`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added `none` to `CustomProviderDefinitionAuthenticateVia`
    * Added `none` to `UpdateCustomProviderDefinitionAuthenticateVia`
    * Added `none` to `DataIntegrationCustomProviderAuthenticateVia`
  * **[protected_resources](https://workos.com/docs/reference/protected-resource)**:
    * Added endpoint `PUT /protected_resources/{id}/agent_blueprints/{agent_blueprint_id}`
    * Added endpoint `DELETE /protected_resources/{id}/agent_blueprints/{agent_blueprint_id}`
    * Added model `ProtectedResourcePermission`
    * Added model `ProtectedResourcePermissionList`
    * Added model `ProtectedResourcePermissionListListMetadata`
    * Added model `ProtectedResourcesCreateRequestPermission`
    * Added model `ProtectedResourcesLinkPermissionsRequest`
    * Added model `ProtectedResourcesLinkPermissionsRequestPermission`
    * Added model `ProtectedResourcesLinkPermissionRequest`
    * Added `permissions` to `ProtectedResourcesCreateRequest`
    * Added enum `ProtectedResourcePermissionKind`
    * Added enum `ProtectedResourcesCreateRequestPermissionKind`
    * Added enum `ProtectedResourcesLinkPermissionsRequestPermissionKind`
    * Added enum `ProtectedResourcesLinkPermissionRequestKind`
    * Added endpoint `GET /protected_resources/{id}/permissions`
    * Added endpoint `POST /protected_resources/{id}/permissions`
    * Added endpoint `PUT /protected_resources/{id}/permissions/{permission_slug}`
    * Added endpoint `DELETE /protected_resources/{id}/permissions/{permission_slug}`
    * Added model `ProtectedResourceList`
    * Added model `ProtectedResourceListListMetadata`
    * Added model `ProtectedResourcesCreateRequest`
    * Added model `ProtectedResourcesUpdateRequest`
    * Added enum `ProtectedResourcesCreateRequestKind`
    * Added service `ProtectedResources`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Added model `InvalidLogoutUriErrorBody`
    * Added model `InvalidWildcardLogoutUriErrorBody`
    * Added model `LogoutUri`
    * Added model `LogoutUrisCreateRequest`
    * Added service `UserManagementLogoutUris`
    * Added model `DefaultRedirectUriRequiredErrorBody`
    * Added model `WildcardDefaultRedirectUriNotAllowedErrorBody`
    * Added model `UpdateRedirectUri`
    * Added endpoint `GET /user_management/redirect_uris/{id}`
    * Added endpoint `PATCH /user_management/redirect_uris/{id}`
  * **[vault](https://workos.com/docs/reference/vault)**:
    * Added model `DeleteVaultKeyResponse`
    * Added model `UpdateVaultKeyRequest`
    * Added model `UpdateVaultKeyResponse`
    * Added model `VaultKey`
    * Added model `VaultKeyListResponse`
    * Added model `VaultKeyMetadataRequest`
    * Added model `VaultKeyMetadataResponse`
    * Added model `VaultKeyRotation`
    * Added model `VaultKeySummary`
    * Added enum `VaultKeyProvider`
    * Added enum `VaultKeySummaryProvider`
    * Added endpoint `GET /vault/v1/keys`
    * Added endpoint `PUT /vault/v1/keys/metadata`
    * Added endpoint `GET /vault/v1/keys/{id}`
    * Added endpoint `PUT /vault/v1/keys/{id}`
    * Added endpoint `DELETE /vault/v1/keys/{id}`
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Added `agent.identity.deleted` to `CreateWebhookEndpointEvents`
    * Added `agent.identity.merged` to `CreateWebhookEndpointEvents`
    * Added `agent.identity.deleted` to `UpdateWebhookEndpointEvents`
    * Added `agent.identity.merged` to `UpdateWebhookEndpointEvents`
    * Added `protected_resource.created` to `CreateWebhookEndpointEvents`
    * Added `protected_resource.deleted` to `CreateWebhookEndpointEvents`
    * Added `protected_resource.updated` to `CreateWebhookEndpointEvents`
    * Added `protected_resource.created` to `UpdateWebhookEndpointEvents`
    * Added `protected_resource.deleted` to `UpdateWebhookEndpointEvents`
    * Added `protected_resource.updated` to `UpdateWebhookEndpointEvents`

  **Fixes**
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Changed the type of `ClaimViewResponse.user_code`
  * **[events](https://workos.com/docs/reference/events)**:
    * Updated model `EventSchema`
  * **[protected_resources](https://workos.com/docs/reference/protected-resource)**:
    * Changed errors for endpoint `DELETE /protected_resources/{id}`
  * **[sso](https://workos.com/docs/reference/sso)**:
    * Updated endpoint `GET /sso/authorize`
    * Updated endpoint `GET /sso/logout`
    * Updated endpoint `GET /sso/profile`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Updated model `AuthorizationCodeSessionAuthenticateRequest`
    * Updated model `RefreshTokenSessionAuthenticateRequest`
    * Updated model `DeviceCodeSessionAuthenticateRequest`
    * Updated endpoint `GET /sso/jwks/{clientId}`
    * Updated endpoint `GET /user_management/authorize`
    * Updated endpoint `POST /user_management/authorize/device`
    * Updated endpoint `GET /user_management/sessions/logout`

* [#479](https://github.com/workos/workos-php/pull/479) feat(generated)!: regenerate from spec (2 changes)

  **⚠️ Breaking**

  The [v10 migration guide](https://github.com/workos/workos-php/blob/main/docs/V10_MIGRATION_GUIDE.md) shows how to update your code for each change.

  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Changed the type of `WebhookEndpoint::$secret` from `string` to `?string`

  **Features**
  * **[authorization](https://workos.com/docs/reference/fga)**:
    * `Authorization::removeOrganizationRolePermission` now returns a `Role`
  * **[vault](https://workos.com/docs/reference/vault)**:
    * `Vault::deleteKv` now returns a `DeleteObjectResponse`
  * **[organizations](https://workos.com/docs/reference/organization)**:
    * Added `insufficient_scope` to `ErrorBodyCode`
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Added model `InsufficientScopeErrorBodyWithRequiredScope`
    * Made `WebhookEndpoint.secret` optional
    * Changed errors for endpoint `POST /webhook_endpoints`
    * Changed errors for endpoint `PATCH /webhook_endpoints/{id}`

* [#483](https://github.com/workos/workos-php/pull/483) feat(generated): regenerate from spec (3 changes)

  **Features**
  * **[organizations](https://workos.com/docs/reference/organization)**:
    * Added `deprecated_events` to `ErrorBodyCode`
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Added model `DeprecatedEventsErrorBody`

  **Fixes**
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Changed errors for endpoint `POST /webhook_endpoints`
    * Changed errors for endpoint `PATCH /webhook_endpoints/{id}`

## [9.7.0](https://github.com/workos/workos-php/compare/v9.6.0...v9.7.0) (2026-11-13)

### Bug Fixes

* **session:** Reject non-user access tokens in session cookies ([#463](https://github.com/workos/workos-php/issues/463)) ([07a6a12](https://github.com/workos/workos-php/commit/07a6a125bdd5002f9c04b4512a853a7715facdce))

* [#466](https://github.com/workos/workos-php/pull/466) feat(generated): regenerate from spec (1 change)

  **⚠️ Breaking**
  * **[directory_sync](https://workos.com/docs/reference/directory-sync)**:
    * Added parameter `Directories.find.directoryId`
    * Added parameter `Directories.find.groupId`
    * Removed parameter `Directories.find.id`
    * Changed path for endpoint `GET /directories/{directoryId}/groups/{groupId}`
    * Changed server default for parameter `DirectoryGroups.list`
    * Changed server default for parameter `DirectoryGroups.find`
    * Changed server default for parameter `DirectoryUsers.list`
    * Changed server default for parameter `DirectoryUsers.find`

  **Features**
  * **[directory_sync](https://workos.com/docs/reference/directory-sync)**:
    * Added endpoint `GET /directories/{id}`
    * Added endpoint `GET /directories/{directoryId}/groups`
    * Added endpoint `GET /directories/{directoryId}/users`
    * Added endpoint `GET /directories/{directoryId}/users/{userId}`
  * **[multi_factor_auth](https://workos.com/docs/reference/authkit/mfa)**:
    * Added model `TooManyFailedVerificationAttemptsErrorBodyWithRetryAfter`
    * Changed errors for endpoint `POST /auth/challenges/{id}/verify`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added `config` to `CreateOrganizationConnectedAccount`
    * Added `metadata` to `CreateOrganizationConnectedAccount`
    * Added `config` to `OrganizationConnectedAccount`
    * Added `config` to `CreateConnectedAccount`
    * Added `metadata` to `CreateConnectedAccount`
    * Added `config` to `ConnectedAccountInput`
    * Added `too_many_failed_verification_attempts` to `ErrorBodyCode`
    * Added `ip_address_required` to `ErrorBodyCode`
    * Added enum `PipesProviderOwnership`
    * Added parameter `PipesProvider.listForOrganization.ownership`
    * Changed errors for endpoint `GET /organizations/{organizationId}/data_integration_configurations`
    * Added parameter `PipesProvider.configure.ownership`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Added `radar_detection_id` to `PolicyDeniedErrorBody`
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Added `feature_flags.flag.created` to `CreateWebhookEndpointEvents`
    * Added `feature_flags.flag.updated` to `CreateWebhookEndpointEvents`
    * Added `feature_flags.flag.deleted` to `CreateWebhookEndpointEvents`
    * Added `feature_flags.flag_rule.created` to `CreateWebhookEndpointEvents`
    * Added `feature_flags.flag_rule.updated` to `CreateWebhookEndpointEvents`
    * Added `feature_flags.flag_target.created` to `CreateWebhookEndpointEvents`
    * Added `feature_flags.flag_rule.deleted` to `CreateWebhookEndpointEvents`
    * Added `feature_flags.flag_target.deleted` to `CreateWebhookEndpointEvents`
    * Added `feature_flags.flag.created` to `UpdateWebhookEndpointEvents`
    * Added `feature_flags.flag.updated` to `UpdateWebhookEndpointEvents`
    * Added `feature_flags.flag.deleted` to `UpdateWebhookEndpointEvents`
    * Added `feature_flags.flag_rule.created` to `UpdateWebhookEndpointEvents`
    * Added `feature_flags.flag_rule.updated` to `UpdateWebhookEndpointEvents`
    * Added `feature_flags.flag_target.created` to `UpdateWebhookEndpointEvents`
    * Added `feature_flags.flag_rule.deleted` to `UpdateWebhookEndpointEvents`
    * Added `feature_flags.flag_target.deleted` to `UpdateWebhookEndpointEvents`

  **Fixes**
  * **[directory_sync](https://workos.com/docs/reference/directory-sync)**:
    * Changed response of `Directories.find` from `Directory` to `DirectoryGroup`
    * Updated endpoint `GET /directory_groups`
    * Updated endpoint `GET /directory_groups/{id}`
    * Updated endpoint `GET /directory_users`
    * Updated endpoint `GET /directory_users/{id}`
  * **[events](https://workos.com/docs/reference/events)**:
    * Updated model `EventSchema`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Removed `policy_denied` from `ErrorBodyCode`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Changed errors for endpoint `POST /user_management/users`
    * Changed errors for endpoint `POST /user_management/magic_auth`
    * Changed errors for endpoint `POST /user_management/authenticate`

* [#467](https://github.com/workos/workos-php/pull/467) feat(generated): regenerate from spec (1 change)

  **Features**
  * **[sso](https://workos.com/docs/reference/sso)**:
    * Added enum `ConnectionsState`
    * Added parameter `Connections.list.state`

## [9.6.0](https://github.com/workos/workos-php/compare/v9.5.0...v9.6.0) (2026-11-04)

### Bug Fixes

* handle Guzzle 8 network and response timeout exceptions ([#458](https://github.com/workos/workos-php/issues/458)) ([ca02b5c](https://github.com/workos/workos-php/commit/ca02b5cc1e4ece0d67ee6f9199e51aafdf8820d2))
* Send one Idempotency-Key on every POST and its retries ([#457](https://github.com/workos/workos-php/issues/457)) ([8e82d9d](https://github.com/workos/workos-php/commit/8e82d9dbf1a968eabdc367f2d344e857968b9a30))

* [#462](https://github.com/workos/workos-php/pull/462) feat(generated)!: regenerate from spec (6 changes)

  **⚠️ Breaking**
  * **[groups](https://workos.com/docs/reference/groups)**:
    * Removed model `ReplaceGroupMemberships`
    * Removed endpoint `PUT /organizations/{organizationId}/groups/{groupId}/organization-memberships`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Removed model `ConnectedAccountWriteResponse`
    * Removed model `ConnectedAccountWriteResponseWarning`
    * Removed enum `ConnectedAccountWriteResponseConnectionRole`
    * Removed enum `ConnectedAccountWriteResponseAuthMethod`
    * Removed enum `ConnectedAccountWriteResponseState`
    * Removed model `ReauthorizeDataIntegrationsUpsertApiKeyRequest`
    * Removed model `DataIntegrationsUpsertApiKeyRequest2`
    * Removed model `AddDataIntegrationsGetDataIntegrationAuthorizeUrlRequest`
    * Removed model `ReauthorizeDataIntegrationsGetDataIntegrationAuthorizeUrlRequest`
    * Removed model `ReauthorizeDataIntegrationsUpsertClientCredentialsRequest`
    * Removed model `DataIntegrationsUpsertClientCredentialsRequest2`
    * Removed enum `ReauthorizeDataIntegrationsUpsertApiKeyRequestConnectionOwner`
    * Removed enum `DataIntegrationsUpsertApiKeyRequest2ConnectionOwner`
    * Removed enum `AddDataIntegrationsGetDataIntegrationAuthorizeUrlRequestConnectionOwner`
    * Removed enum `ReauthorizeDataIntegrationsGetDataIntegrationAuthorizeUrlRequestConnectionOwner`
    * Removed enum `ReauthorizeDataIntegrationsUpsertClientCredentialsRequestConnectionOwner`
    * Removed enum `DataIntegrationsUpsertClientCredentialsRequest2ConnectionOwner`

  **Features**
  * **[admin_portal](https://workos.com/docs/reference/admin-portal)**:
    * Added `action_denied` to `ErrorBodyCode`
    * Added `group_membership_update_overlap` to `ErrorBodyCode`
  * **[connect](https://workos.com/docs/reference/workos-connect/standalone)**:
    * Added `cors_origins` to Connect models
  * **[events](https://workos.com/docs/reference/events)**:
    * Changed parameter `Events.list.range_start`
    * Changed parameter `Events.list.range_end`
  * **[groups](https://workos.com/docs/reference/groups)**:
    * Added model `PatchGroupMemberships`
    * Added endpoint `PATCH /organizations/{organizationId}/groups/{groupId}/organization-memberships`
    * Added model `ReplaceGroupMemberships`
    * Added endpoint `PUT /organizations/{organizationId}/groups/{groupId}/organization-memberships`
  * **[organizations](https://workos.com/docs/reference/organization)**:
    * Changed errors for endpoint `POST /organizations/{organization_id}/it_contacts/{contact_id}/invite`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added model `DataIntegrationFinishConnectionResponse`
    * Added model `DataIntegrationsFinishConnectionRequest`
    * Added model `DataIntegrationsFinishConnectionError400`
    * Added model `DataIntegrationsFinishConnectionError4002`
    * Added model `DataIntegrationsFinishConnectionError403`
    * Added model `DataIntegrationsGetDataIntegrationAuthorizeUrlError4002`
    * Added `completion` to `DataIntegrationAuthorizeUrlResponse`
    * Added `code_challenge` to `DataIntegrationsGetDataIntegrationAuthorizeUrlRequest`
    * Added `code_challenge_method` to `DataIntegrationsGetDataIntegrationAuthorizeUrlRequest`
    * Added `code` to `DataIntegrationsGetDataIntegrationAuthorizeUrlError400`
    * Added enum `DataIntegrationsFinishConnectionError400Code`
    * Added enum `DataIntegrationsGetDataIntegrationAuthorizeUrlError400Code`
    * Added endpoint `POST /data-integrations/finish`
    * Added model `ConnectedAccountWarning`
    * Added model `DataIntegrationsListResponseDataConnectedAccountWarning`
    * Added `warnings` to `ConnectedAccount`
    * Added `warnings` to `DataIntegrationsListResponseDataConnectedAccount`
    * Added `connection_intent` to `DataIntegrationsUpsertApiKeyRequest`
    * Added `connected_account_id` to `DataIntegrationsUpsertApiKeyRequest`
    * Added `connection_intent` to `DataIntegrationsGetDataIntegrationAuthorizeUrlRequest`
    * Added `connected_account_id` to `DataIntegrationsGetDataIntegrationAuthorizeUrlRequest`
    * Added `connection_intent` to `DataIntegrationsUpsertClientCredentialsRequest`
    * Added `connected_account_id` to `DataIntegrationsUpsertClientCredentialsRequest`
    * Added enum `DataIntegrationsGetDataIntegrationAuthorizeUrlRequestConnectionIntent`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Added model `SendVerificationEmail`
    * Added `locale` to `CreateMagicCodeAndReturn`
    * Added `locale` to `CreatePasswordResetToken`
    * Added `locale` to `SendEmailChange`
    * Added enum `CreateMagicCodeAndReturnLocale`
    * Added enum `SendVerificationEmailLocale`
    * Added enum `CreatePasswordResetTokenLocale`
    * Added enum `SendEmailChangeLocale`
  * **[widgets](https://workos.com/docs/reference/widgets)**:
    * Added `widgets:user-api-keys:manage-self` to `WidgetSessionTokenScopes`
    * Added `widgets:user-api-keys:manage-all` to `WidgetSessionTokenScopes`

  **Fixes**
  * **[organizations](https://workos.com/docs/reference/organization)**:
    * Changed errors for endpoint `POST /organizations/{organization_id}/it_contacts/{contact_id}/invite`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Changed the type of `DataIntegrationsGetDataIntegrationAuthorizeUrlError400.message`
    * Changed errors for endpoint `POST /data-integrations/{slug}/authorize`
    * Changed response of `Pipes.createApiKeyConnection` from `ConnectedAccountWriteResponse` to `ConnectedAccount`
    * Changed response of `Pipes.upsertApiKey` from `ConnectedAccountWriteResponse` to `ConnectedAccount`
    * Changed response of `Pipes.createClientCredentialsConnection` from `ConnectedAccountWriteResponse` to `ConnectedAccount`
    * Changed response of `Pipes.upsertClientCredentials` from `ConnectedAccountWriteResponse` to `ConnectedAccount`
    * Changed response of `OrganizationsDataProviders.createOrganizationDataInstallation` from `ConnectedAccountWriteResponse` to `ConnectedAccount`
    * Changed response of `OrganizationsDataProviders.updateOrganizationDataInstallation` from `ConnectedAccountWriteResponse` to `ConnectedAccount`
    * Changed response of `UserManagementDataProviders.createUserDataInstallation` from `ConnectedAccountWriteResponse` to `ConnectedAccount`
    * Changed response of `UserManagementDataProviders.updateUserDataInstallation` from `ConnectedAccountWriteResponse` to `ConnectedAccount`
    * Changed request body for `Pipes.upsertApiKey`
    * Changed request body for `Pipes.getDataIntegrationAuthorizeUrl`
    * Changed request body for `Pipes.upsertClientCredentials`
  * **[sso](https://workos.com/docs/reference/sso)**:
    * Changed errors for endpoint `POST /sso/logout/authorize`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Changed errors for endpoint `POST /user_management/authenticate`
    * Changed request body for `UserManagementUsers.sendVerificationEmail`
    * Changed errors for endpoint `POST /user_management/users/{id}/email_verification/send`
    * Changed errors for endpoint `POST /user_management/invitations`
    * Changed errors for endpoint `POST /user_management/invitations/{id}/resend`
    * Changed errors for endpoint `POST /user_management/waitlist_entries/{id}/approve`

## [9.5.0](https://github.com/workos/workos-php/compare/v9.4.0...v9.5.0) (2026-10-19)

### Miscellaneous Chores

* **deps:** update github-actions versions ([#453](https://github.com/workos/workos-php/issues/453)) ([35c9dd2](https://github.com/workos/workos-php/commit/35c9dd2f4acd6cfb2d23d7531b84015689815ad1))
* use American spelling and add agent spelling rule ([#455](https://github.com/workos/workos-php/issues/455)) ([68cd9ea](https://github.com/workos/workos-php/commit/68cd9eabd5cb2b4dd7ce9fe071307d274ce9a5cb))

* [#447](https://github.com/workos/workos-php/pull/447) feat(generated): regenerate from spec

  **Features**
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Added model `UserRoleAssignmentSourceGroup`
    * Added `group` to `UserRoleAssignmentSource`

* [#452](https://github.com/workos/workos-php/pull/452) feat(generated)!: regenerate from spec (9 changes)

  **⚠️ Breaking**
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Removed model `AddDataIntegrationsUpsertApiKeyRequest`
    * Removed model `AddDataIntegrationsUpsertClientCredentialsRequest`
    * Removed enum `AddDataIntegrationsUpsertApiKeyRequestConnectionOwner`
    * Removed enum `AddDataIntegrationsUpsertClientCredentialsRequestConnectionOwner`

  **Features**
  * **[admin_portal](https://workos.com/docs/reference/admin-portal)**:
    * Added model `RevokeLink`
    * Added `external_user_id` to `GenerateLink`
    * Added endpoint `POST /portal/revoke_link`
    * Changed errors for endpoint `POST /portal/generate_link`
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Added model `AgentBlueprintInvocableAs`
    * Added model `AgentBlueprintsCreateRequestInvocableAs`
    * Added model `AgentBlueprintsUpdateRequestInvocableAs`
    * Added `invocable_as` to `AgentBlueprint`
    * Added `invocable_as` to `AgentBlueprintsCreateRequest`
    * Added `invocable_as` to `AgentBlueprintsUpdateRequest`
    * Added enum `AgentBlueprintInvocableAsInstanceTypes`
    * Added enum `AgentBlueprintsCreateRequestInvocableAsInstanceTypes`
    * Added enum `AgentBlueprintsUpdateRequestInvocableAsInstanceTypes`
  * **[audit_logs](https://workos.com/docs/reference/audit-logs)**:
    * Changed errors for endpoint `GET /audit_logs/actions`
    * Changed errors for endpoint `GET /audit_logs/actions/{actionName}/schemas`
    * Changed errors for endpoint `POST /audit_logs/actions/{actionName}/schemas`
    * Changed errors for endpoint `POST /audit_logs/events`
    * Changed errors for endpoint `POST /audit_logs/exports`
    * Changed errors for endpoint `GET /audit_logs/exports/{auditLogExportId}`
  * **[authorization](https://workos.com/docs/reference/fga)**:
    * Changed errors for endpoint `GET /authorization/organization_memberships/{organization_membership_id}/role_assignments`
    * Changed errors for endpoint `POST /authorization/groups/{group_id}/role_assignments`
    * Changed errors for endpoint `PUT /authorization/groups/{group_id}/role_assignments`
    * Changed errors for endpoint `GET /authorization/groups/{group_id}/role_assignments/{role_assignment_id}`
    * Changed errors for endpoint `POST /authorization/organization_memberships/{organization_membership_id}/check`
    * Changed errors for endpoint `GET /authorization/organization_memberships/{organization_membership_id}/resources`
    * Changed errors for endpoint `GET /authorization/organization_memberships/{organization_membership_id}/resources/{resource_id}/permissions`
    * Changed errors for endpoint `GET /authorization/organization_memberships/{organization_membership_id}/resources/{resource_type_slug}/{external_id}/permissions`
    * Changed errors for endpoint `POST /authorization/organization_memberships/{organization_membership_id}/role_assignments`
    * Changed errors for endpoint `GET /authorization/organizations/{organization_id}/resources/{resource_type_slug}/{external_id}`
    * Changed errors for endpoint `PATCH /authorization/organizations/{organization_id}/resources/{resource_type_slug}/{external_id}`
    * Changed errors for endpoint `GET /authorization/organizations/{organization_id}/resources/{resource_type_slug}/{external_id}/organization_memberships`
    * Changed errors for endpoint `GET /authorization/organizations/{organization_id}/resources/{resource_type_slug}/{external_id}/role_assignments`
    * Changed errors for endpoint `GET /authorization/resources`
    * Changed errors for endpoint `POST /authorization/resources`
    * Changed errors for endpoint `GET /authorization/resources/{resource_id}`
    * Changed errors for endpoint `PATCH /authorization/resources/{resource_id}`
    * Changed errors for endpoint `GET /authorization/resources/{resource_id}/organization_memberships`
    * Changed errors for endpoint `GET /authorization/resources/{resource_id}/role_assignments`
  * **[directory_sync](https://workos.com/docs/reference/directory-sync)**:
    * Added model `DirectorySyncResponse`
    * Added model `DirectorySyncRateLimitError`
    * Added endpoint `POST /directories/{id}/sync`
  * **[feature_flags](https://workos.com/docs/reference/feature-flags)**:
    * Changed errors for endpoint `PUT /feature-flags/{slug}/disable`
    * Changed errors for endpoint `PUT /feature-flags/{slug}/enable`
  * **[organization_membership](https://workos.com/docs/reference/authkit/organization-membership)**:
    * Changed errors for endpoint `DELETE /user_management/organization_memberships/{id}`
  * **[organizations](https://workos.com/docs/reference/organization)**:
    * Changed errors for endpoint `GET /organizations/{id}/audit_logs_retention`
    * Changed errors for endpoint `PUT /organizations/{id}/audit_logs_retention`
    * Changed errors for endpoint `POST /organizations/{organization_id}/it_contacts/{contact_id}/invite`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added `established_by_user_id` to `ConnectedAccountWriteResponse`
    * Added `state_reason` to `ConnectedAccountWriteResponse`
    * Added `established_by_user_id` to `ConnectedAccount`
    * Added `state_reason` to `ConnectedAccount`
    * Added `established_by_user_id` to `DataIntegrationsListResponseDataConnectedAccount`
    * Added `state_reason` to `DataIntegrationsListResponseDataConnectedAccount`
    * Changed idempotency-key contract for endpoint `POST /data-integrations/{slug}/api-key`
    * Changed idempotency-key contract for endpoint `POST /data-integrations/{slug}/client-credentials`
    * Changed idempotency-key contract for endpoint `POST /organizations/{organization_id}/connected_accounts/{slug}`
    * Changed idempotency-key contract for endpoint `POST /user_management/users/{user_id}/connected_accounts/{slug}`
    * Added model `ConnectedAccountWriteResponse`
    * Added model `ConnectedAccountWriteResponseWarning`
    * Added `account_display_name` to `CreateOrganizationConnectedAccount`
    * Added `account_identifier` to `CreateOrganizationConnectedAccount`
    * Added `account_display_name` to `OrganizationConnectedAccount`
    * Added `account_identifier` to `OrganizationConnectedAccount`
    * Added `account_display_name` to `CreateConnectedAccount`
    * Added `account_identifier` to `CreateConnectedAccount`
    * Added `account_display_name` to `ConnectedAccountInput`
    * Added `account_identifier` to `ConnectedAccountInput`
    * Added `account_display_name` to `DataIntegrationsCreateApiKeyConnectionRequest`
    * Added `account_identifier` to `DataIntegrationsCreateApiKeyConnectionRequest`
    * Added `account_display_name` to `DataIntegrationsUpsertApiKeyRequest`
    * Added `account_identifier` to `DataIntegrationsUpsertApiKeyRequest`
    * Added `account_display_name` to `ReauthorizeDataIntegrationsUpsertApiKeyRequest`
    * Added `account_identifier` to `ReauthorizeDataIntegrationsUpsertApiKeyRequest`
    * Added `account_display_name` to `DataIntegrationsUpsertApiKeyRequest2`
    * Added `account_identifier` to `DataIntegrationsUpsertApiKeyRequest2`
    * Added `account_display_name` to `DataIntegrationsGetDataIntegrationAuthorizeUrlRequest`
    * Added `account_display_name` to `AddDataIntegrationsGetDataIntegrationAuthorizeUrlRequest`
    * Added `account_display_name` to `ReauthorizeDataIntegrationsGetDataIntegrationAuthorizeUrlRequest`
    * Added `account_display_name` to `DataIntegrationsCreateClientCredentialsConnectionRequest`
    * Added `account_identifier` to `DataIntegrationsCreateClientCredentialsConnectionRequest`
    * Added `account_display_name` to `DataIntegrationsUpsertClientCredentialsRequest`
    * Added `account_identifier` to `DataIntegrationsUpsertClientCredentialsRequest`
    * Added `account_display_name` to `ReauthorizeDataIntegrationsUpsertClientCredentialsRequest`
    * Added `account_identifier` to `ReauthorizeDataIntegrationsUpsertClientCredentialsRequest`
    * Added `account_display_name` to `DataIntegrationsUpsertClientCredentialsRequest2`
    * Added `account_identifier` to `DataIntegrationsUpsertClientCredentialsRequest2`
    * Added enum `ConnectedAccountWriteResponseConnectionRole`
    * Added enum `ConnectedAccountWriteResponseAuthMethod`
    * Added enum `ConnectedAccountWriteResponseState`
    * Changed errors for endpoint `POST /data-integrations/{slug}/api-key`
    * Changed errors for endpoint `POST /data-integrations/{slug}/authorize`
    * Changed errors for endpoint `POST /data-integrations/{slug}/client-credentials`
    * Added model `AddDataIntegrationsGetDataIntegrationAuthorizeUrlRequest`
    * Added model `ReauthorizeDataIntegrationsGetDataIntegrationAuthorizeUrlRequest`
    * Added enum `AddDataIntegrationsGetDataIntegrationAuthorizeUrlRequestConnectionOwner`
    * Added enum `ReauthorizeDataIntegrationsGetDataIntegrationAuthorizeUrlRequestConnectionOwner`
    * Added model `DataIntegrationsCreateApiKeyConnectionRequest`
    * Added model `DataIntegrationsCreateClientCredentialsConnectionRequest`
    * Added enum `DataIntegrationsCreateApiKeyConnectionRequestConnectionOwner`
    * Added enum `DataIntegrationsCreateClientCredentialsConnectionRequestConnectionOwner`
    * Added endpoint `POST /data-integrations/{slug}/api-key`
    * Added endpoint `POST /data-integrations/{slug}/client-credentials`
    * Added `config` to `DataIntegrationVendedCredential`
    * Added model `DataIntegrationVendedCredential`
    * Added model `CreateOrganizationConnectedAccount`
    * Added model `CreateConnectedAccount`
    * Added model `AddDataIntegrationsUpsertApiKeyRequest`
    * Added model `ReauthorizeDataIntegrationsUpsertApiKeyRequest`
    * Added model `DataIntegrationsUpsertApiKeyRequest2`
    * Added model `AddDataIntegrationsUpsertClientCredentialsRequest`
    * Added model `ReauthorizeDataIntegrationsUpsertClientCredentialsRequest`
    * Added model `DataIntegrationsUpsertClientCredentialsRequest2`
    * Added enum `CreateOrganizationConnectedAccountState`
    * Added enum `CreateConnectedAccountState`
    * Added enum `AddDataIntegrationsUpsertApiKeyRequestConnectionOwner`
    * Added enum `ReauthorizeDataIntegrationsUpsertApiKeyRequestConnectionOwner`
    * Added enum `DataIntegrationsUpsertApiKeyRequest2ConnectionOwner`
    * Added enum `AddDataIntegrationsUpsertClientCredentialsRequestConnectionOwner`
    * Added enum `ReauthorizeDataIntegrationsUpsertClientCredentialsRequestConnectionOwner`
    * Added enum `DataIntegrationsUpsertClientCredentialsRequest2ConnectionOwner`
    * Added parameter `OrganizationsDataProviders.updateOrganizationDataInstallation.connection_intent`
    * Added parameter `UserManagementDataProviders.updateUserDataInstallation.connection_intent`
    * Added model `OrganizationConnectedAccount`
    * Added enum `OrganizationConnectedAccountState`
  * **[radar](https://workos.com/docs/reference/radar)**:
    * Changed errors for endpoint `POST /radar/attempts`
    * Changed errors for endpoint `PUT /radar/attempts/{id}`
    * Changed errors for endpoint `POST /radar/lists/{type}/{action}`
  * **[sso](https://workos.com/docs/reference/sso)**:
    * Added `code_verifier` to `TokenQuery`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Changed errors for endpoint `POST /user_management/invitations`
    * Changed errors for endpoint `POST /user_management/invitations/{id}/resend`
    * Changed errors for endpoint `POST /user_management/waitlist_entries/{id}/approve`
    * Changed errors for endpoint `PUT /user_management/users/{id}`

  **Fixes**
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Changed errors for endpoint `POST /agents/blueprints/{agent_blueprint_id}/tokens`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Changed response of `Pipes.createApiKeyConnection` from `ConnectedAccount` to `ConnectedAccountWriteResponse`
    * Changed response of `Pipes.upsertApiKey` from `ConnectedAccount` to `ConnectedAccountWriteResponse`
    * Changed response of `Pipes.createClientCredentialsConnection` from `ConnectedAccount` to `ConnectedAccountWriteResponse`
    * Changed response of `Pipes.upsertClientCredentials` from `ConnectedAccount` to `ConnectedAccountWriteResponse`
    * Changed response of `OrganizationsDataProviders.createOrganizationDataInstallation` from `ConnectedAccount` to `ConnectedAccountWriteResponse`
    * Changed response of `OrganizationsDataProviders.updateOrganizationDataInstallation` from `ConnectedAccount` to `ConnectedAccountWriteResponse`
    * Changed response of `UserManagementDataProviders.createUserDataInstallation` from `ConnectedAccount` to `ConnectedAccountWriteResponse`
    * Changed response of `UserManagementDataProviders.updateUserDataInstallation` from `ConnectedAccount` to `ConnectedAccountWriteResponse`
    * Changed errors for endpoint `POST /organizations/{organization_id}/connected_accounts/{slug}`
    * Changed errors for endpoint `POST /user_management/users/{user_id}/connected_accounts/{slug}`
    * Changed errors for endpoint `PUT /data-integrations/{slug}/api-key`
    * Changed request body for `Pipes.getDataIntegrationAuthorizeUrl`
    * Changed errors for endpoint `POST /data-integrations/{slug}/authorize`
    * Changed errors for endpoint `PUT /data-integrations/{slug}/client-credentials`
    * Changed request body for `Pipes.upsertApiKey`
    * Changed request body for `Pipes.upsertClientCredentials`
    * Changed the type of `DataIntegrationCredentialsResponse.credential`
    * Removed `connected_account_id` from `DataIntegrationsUpsertApiKeyRequest`
    * Removed `connected_account_id` from `DataIntegrationsUpsertClientCredentialsRequest`
    * Changed request body of `OrganizationsDataProviders.createOrganizationDataInstallation` from `OrganizationConnectedAccount` to `CreateOrganizationConnectedAccount`
    * Changed request body of `UserManagementDataProviders.createUserDataInstallation` from `ConnectedAccountInput` to `CreateConnectedAccount`
    * Changed request body of `OrganizationsDataProviders.createOrganizationDataInstallation` from `ConnectedAccountInput` to `OrganizationConnectedAccount`
    * Changed request body of `OrganizationsDataProviders.updateOrganizationDataInstallation` from `ConnectedAccountInput` to `OrganizationConnectedAccount`
    * Changed errors for endpoint `PUT /organizations/{organization_id}/connected_accounts/{slug}`
  * **[sso](https://workos.com/docs/reference/sso)**:
    * Changed errors for endpoint `POST /connections`
    * Changed errors for endpoint `POST /connections/{connectionId}/saml_sp_signing_cert`

* [#454](https://github.com/workos/workos-php/pull/454) feat(generated)!: regenerate from spec (3 changes)

  **Features**
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Changed errors for endpoint `POST /user_management/users`
    * Changed errors for endpoint `POST /user_management/magic_auth`

  **Fixes**
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Changed errors for endpoint `POST /user_management/authenticate`

* [#456](https://github.com/workos/workos-php/pull/456) fix(generated): regenerate from spec

  **Features**
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Added `revoked_at` to `AgentRegistration`
    * Added endpoint `POST /agents/registrations/{id}/revoke`

## [9.4.0](https://github.com/workos/workos-php/compare/v9.3.0...v9.4.0) (2026-09-18)

### Features

* Add optional issuer check to SessionManager authenticate ([#440](https://github.com/workos/workos-php/issues/440)) ([47e8606](https://github.com/workos/workos-php/commit/47e86069d3a6fa66817c0e7d06fd80f85d0670f3))


### Bug Fixes

* **passwordless:** encode session IDs in send URLs ([#441](https://github.com/workos/workos-php/issues/441)) ([6b83721](https://github.com/workos/workos-php/commit/6b8372196a9dc84b6aab77b52898b201b8f155ec))
* **session:** require valid JWT expiration ([#442](https://github.com/workos/workos-php/issues/442)) ([717b3cf](https://github.com/workos/workos-php/commit/717b3cf6ce1a8ad6baaf602115005707c11d2e87))


### Miscellaneous Chores

* **deps:** update actions/deploy-pages action to v5.0.1 ([#444](https://github.com/workos/workos-php/issues/444)) ([7282b2c](https://github.com/workos/workos-php/commit/7282b2c0b745495f1e5ed48cfb6ab8a17e798468))

* [#438](https://github.com/workos/workos-php/pull/438) fix(generated): regenerate from spec

  **Features**
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added `connected_account_id` to `DataIntegrationsVendCredentialsRequest`
    * Added `connected_account_id` to `DataIntegrationsGetUserTokenRequest`
    * Added parameter `UserManagementDataProviders.getUserDataInstallation.connected_account_id`
    * Changed errors for endpoint `GET /user_management/users/{user_id}/connected_accounts/{slug}`
    * Added parameter `UserManagementDataProviders.updateUserDataInstallation.connected_account_id`
    * Changed errors for endpoint `PUT /user_management/users/{user_id}/connected_accounts/{slug}`
    * Added parameter `UserManagementDataProviders.deleteUserDataInstallation.connected_account_id`
    * Changed errors for endpoint `DELETE /user_management/users/{user_id}/connected_accounts/{slug}`
    * Added `connected_accounts` to `DataIntegrationsListResponseData`
    * Changed errors for endpoint `PUT /data-integrations/{slug}`
    * Changed errors for endpoint `PUT /data-integrations/{slug}/api-key`
    * Changed errors for endpoint `PUT /data-integrations/{slug}/client-credentials`
    * Changed errors for endpoint `POST /data-integrations/{slug}/credentials`
    * Changed errors for endpoint `POST /data-integrations/{provider}/token`

* [#443](https://github.com/workos/workos-php/pull/443) feat(generated): regenerate from spec (4 changes)

  **Features**
  * **[admin_portal](https://workos.com/docs/reference/admin-portal)**:
    * Changed the format of `PortalLinkResponse.link`
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Added parameter `AgentsSessions.list.organization_id`
    * Changed the format of `ClaimViewResponse.user_code`
    * Changed the format of `AgentAdminValidateCredentialRequest.credential`
  * **[api_keys](https://workos.com/docs/reference/authkit/api-keys)**:
    * Changed the format of `ValidateApiKey.value`
    * Changed the format of `OrganizationApiKeyWithValue.value`
    * Changed the format of `UserApiKeyWithValue.value`
  * **[multi_factor_auth](https://workos.com/docs/reference/authkit/mfa)**:
    * Changed the format of `AuthenticationChallenge.code`
    * Changed the format of `AuthenticationFactorEnrolledTotp.secret`
    * Changed the format of `AuthenticationFactorEnrolledTotp.qr_code`
    * Changed the format of `AuthenticationFactorEnrolledTotp.uri`
    * Changed the format of `AuthenticationChallengesVerifyRequest.code`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added `supports_multiple_connections` to `DataIntegrationsVendCredentialsRequest`
    * Added `supports_multiple_connections` to `DataIntegrationsGetUserTokenRequest`
    * Added parameter `UserManagementDataProviders.getUserDataInstallation.supports_multiple_connections`
    * Added parameter `UserManagementDataProviders.updateUserDataInstallation.supports_multiple_connections`
    * Added parameter `UserManagementDataProviders.deleteUserDataInstallation.supports_multiple_connections`
    * Added parameter `UserManagementDataProviders.getUserDataIntegrations.supports_multiple_connections`
    * Added enum `PipesOwnership`
    * Added `user` to `CreateDataIntegrationOwnership`
    * Added `user` to `DataIntegrationOwnership`
    * Added endpoint `GET /data-integrations/{slug}/organization`
    * Added endpoint `PUT /data-integrations/{slug}/organization`
    * Added endpoint `DELETE /data-integrations/{slug}/organization`
    * Added parameter `Pipes.listDataIntegrations.ownership`
    * Changed errors for endpoint `GET /data-integrations`
    * Changed errors for endpoint `PUT /user_management/users/{user_id}/connected_accounts/{slug}`
    * Changed errors for endpoint `DELETE /user_management/users/{user_id}/connected_accounts/{slug}`
    * Changed the format of `DataIntegrationCredentialsResponseCredential.value`
    * Added `connection_owner` to `DataIntegrationsUpsertApiKeyRequest`
    * Added `connection_owner` to `DataIntegrationsUpsertClientCredentialsRequest`
    * Added enum `DataIntegrationsUpsertApiKeyRequestConnectionOwner`
    * Added enum `DataIntegrationsUpsertClientCredentialsRequestConnectionOwner`
    * Added model `AccountSelectionRequiredError`
    * Added `connected_account_id` to `DataIntegrationsUpsertApiKeyRequest`
    * Added `connected_account_id` to `DataIntegrationsUpsertClientCredentialsRequest`
    * Added `ownership` to `CreateDataIntegration`
    * Added `ownership` to `DataIntegration`
    * Added `connection_owner` to `DataIntegrationsVendCredentialsRequest`
    * Added `connection_owner` to `DataIntegrationsGetUserTokenRequest`
    * Added enum `CreateDataIntegrationOwnership`
    * Added enum `DataIntegrationOwnership`
    * Added enum `DataIntegrationsVendCredentialsRequestConnectionOwner`
    * Added enum `DataIntegrationsGetUserTokenRequestConnectionOwner`
    * Changed errors for endpoint `POST /data-integrations/{slug}/credentials`
    * Changed errors for endpoint `POST /data-integrations/{provider}/token`
  * **[sso](https://workos.com/docs/reference/sso)**:
    * Changed the format of `CreateConnectionKeyPair.key`
    * Changed the format of `TokenQuery.code`
    * Changed the format of `SSOLogoutAuthorizeResponse.logout_url`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Added model `CreateAuthkitOAuthResource`
    * Added model `AuthkitOAuthResource`
    * Added service `UserManagementAuthkitOAuthResources`
    * Changed the format of `DeviceAuthorizationResponse.verification_uri_complete`
    * Changed the format of `VerifyEmailAddress.code`
    * Changed the format of `ConfirmEmailChange.code`
    * Changed the format of `MagicAuth.code`
    * Changed the format of `UserInvite.accept_invitation_url`
    * Changed the format of `EmailVerification.code`
    * Changed the format of `PasswordReset.password_reset_url`
    * Changed the format of `AuthenticateResponse.authkit_authorization_code`
    * Changed the format of `DeviceAuthorizationResponse.device_code`
    * Changed the format of `DeviceAuthorizationResponse.user_code`
    * Changed the format of `AuthorizationCodeSessionAuthenticateRequest.code`
    * Changed the format of `AuthorizationCodeSessionAuthenticateRequest.code_verifier`
    * Changed the format of `MagicAuthCodeSessionAuthenticateRequest.code`
    * Changed the format of `EmailVerificationCodeSessionAuthenticateRequest.code`
    * Changed the format of `MfaTotpSessionAuthenticateRequest.code`
    * Changed the format of `RadarEmailChallengeCodeSessionAuthenticateRequest.code`
    * Changed the format of `RadarSmsChallengeCodeSessionAuthenticateRequest.code`
    * Changed the format of `DeviceCodeSessionAuthenticateRequest.device_code`
    * Changed the format of `Invitation.accept_invitation_url`
    * Changed the format of `MagicAuthSendMagicAuthCodeAndReturnResponse.code`
  * **[radar](https://workos.com/docs/reference/radar)**:
    * Changed the format of `RadarChallenge.code`
  * **[vault](https://workos.com/docs/reference/vault)**:
    * Changed the format of `CreateObjectRequest.value`
    * Changed the format of `VaultObject.value`
    * Changed the format of `UpdateObjectRequest.value`

  **Fixes**
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Removed `userland_user` from `CreateDataIntegrationOwnership`
    * Removed `userland_user` from `DataIntegrationOwnership`
    * Changed errors for endpoint `POST /user_management/users/{user_id}/connected_accounts/{slug}`
    * Changed errors for endpoint `PUT /data-integrations/{slug}/api-key`
    * Changed errors for endpoint `PUT /data-integrations/{slug}/client-credentials`
    * Changed errors for endpoint `POST /data-integrations/{slug}/credentials`
    * Changed errors for endpoint `POST /data-integrations/{provider}/token`
    * Changed errors for endpoint `GET /user_management/users/{user_id}/connected_accounts/{slug}`
    * Changed errors for endpoint `PUT /user_management/users/{user_id}/connected_accounts/{slug}`
    * Changed errors for endpoint `DELETE /user_management/users/{user_id}/connected_accounts/{slug}`
    * Changed the type of `DataIntegrationInstallation.user_id`

* [#445](https://github.com/workos/workos-php/pull/445) fix(generated): regenerate from spec (1 change)

  **Features**
  * **[multi_factor_auth](https://workos.com/docs/reference/authkit/mfa)**:
    * Changed errors for endpoint `POST /auth/factors/{id}/challenge`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added `connection_owner` to `DataIntegrationsListResponseData`
    * Added enum `DataIntegrationsListResponseDataConnectionOwner`
    * Added `connection_role` to `DataIntegrationsListResponseDataConnectedAccount`
    * Added `account_identifier` to `DataIntegrationsListResponseDataConnectedAccount`
    * Added `account_display_name` to `DataIntegrationsListResponseDataConnectedAccount`
    * Added enum `DataIntegrationsListResponseDataConnectedAccountConnectionRole`
    * Added `connection_role` to `DataIntegrationInstallation`
    * Added `account_identifier` to `DataIntegrationInstallation`
    * Added `account_display_name` to `DataIntegrationInstallation`
    * Added enum `DataIntegrationInstallationConnectionRole`
    * Added `connection_owner` to `DataIntegrationsGetDataIntegrationAuthorizeUrlRequest`
    * Added enum `DataIntegrationsGetDataIntegrationAuthorizeUrlRequestConnectionOwner`
    * Added the organization connected-account operations on `Pipes`: `$workos->pipes().getOrganizationConnectedAccount`, `createOrganizationConnectedAccount`, `updateOrganizationConnectedAccount`, `deleteOrganizationConnectedAccount`, `listOrganizationDataProviders`
  * **[connect](https://workos.com/docs/reference/workos-connect/standalone)**:
    * Added `connection_role` to `ConnectedAccount`
    * Added `account_identifier` to `ConnectedAccount`
    * Added `account_display_name` to `ConnectedAccount`
    * Added enum `ConnectedAccountConnectionRole`
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Added `pipes.account_connection.add_failed` to `CreateWebhookEndpointEvents`
    * Added `pipes.account_connection.connected` to `CreateWebhookEndpointEvents`
    * Added `pipes.account_connection.connection_failed` to `CreateWebhookEndpointEvents`
    * Added `pipes.account_connection.disconnected` to `CreateWebhookEndpointEvents`
    * Added `pipes.account_connection.reauthorization_needed` to `CreateWebhookEndpointEvents`
    * Added `pipes.account_connection.add_failed` to `UpdateWebhookEndpointEvents`
    * Added `pipes.account_connection.connected` to `UpdateWebhookEndpointEvents`
    * Added `pipes.account_connection.connection_failed` to `UpdateWebhookEndpointEvents`
    * Added `pipes.account_connection.disconnected` to `UpdateWebhookEndpointEvents`
    * Added `pipes.account_connection.reauthorization_needed` to `UpdateWebhookEndpointEvents`

  **Fixes**
  * **[multi_factor_auth](https://workos.com/docs/reference/authkit/mfa)**:
    * Changed errors for endpoint `POST /auth/factors/{id}/challenge`

* [#446](https://github.com/workos/workos-php/pull/446) fix(generated): regenerate from spec (2 changes)

  **Fixes**
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Removed unused types left behind by earlier renames: `CreateDataIntegrationAuthMethods`
  * **[multi_factor_auth](https://workos.com/docs/reference/authkit/mfa)**:
    * Changed errors for endpoint `POST /auth/factors/{id}/challenge`

## [9.3.0](https://github.com/workos/workos-php/compare/v9.2.0...v9.3.0) (2026-09-01)

### Miscellaneous Chores

* **deps:** pin workos/actions action to 5c7450a ([#430](https://github.com/workos/workos-php/issues/430)) ([f0f66fd](https://github.com/workos/workos-php/commit/f0f66fd20611aca47f096b80772de00f63606bc8))
* **deps:** update github-actions versions ([#431](https://github.com/workos/workos-php/issues/431)) ([a3ac03e](https://github.com/workos/workos-php/commit/a3ac03e52d6304a53d104867fa68a171911359a8))

* [#435](https://github.com/workos/workos-php/pull/435) feat(generated)!: regenerate from spec (4 changes)

  **⚠️ Breaking**
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Removed service `Agents`
  * **[sso](https://workos.com/docs/reference/sso)**:
    * Removed model `TokenBody`
    * Removed enum `TokenBodyGrantType`
    * Removed model `TokenQuery`
    * Changed parameter `SSO.token.grant_type`

  **Features**
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Added model `AgentBlueprint`
    * Added model `AgentInstance`
    * Added model `AgentToken`
    * Added model `AgentInstanceSession`
    * Added model `AgentBlueprintInvocableBy`
    * Added model `AgentBlueprintSessionSetting`
    * Added model `AgentBlueprintsCreateRequest`
    * Added model `AgentBlueprintsCreateRequestInvocableBy`
    * Added model `AgentBlueprintsCreateRequestSessionSetting`
    * Added model `AgentBlueprintsUpdateRequest`
    * Added model `AgentBlueprintsUpdateRequestInvocableBy`
    * Added model `AgentBlueprintsUpdateRequestSessionSetting`
    * Added model `AgentBlueprintsTokenMintTokenRequest`
    * Added enum `AgentInstanceType`
    * Added enum `AgentInstanceSessionStatus`
    * Added enum `AgentBlueprintsTokenMintTokenRequestType`
  * **agents_blueprints**:
    * Added service `AgentsBlueprints`
  * **agents_blueprints_tokens**:
    * Added service `AgentsBlueprintsTokens`
  * **agents_instances**:
    * Added service `AgentsInstances`
  * **agents_registrations**:
    * Added service `AgentsRegistrations`
  * **agents_sessions**:
    * Added service `AgentsSessions`
  * **[organizations](https://workos.com/docs/reference/organization)**:
    * Added `retention_period` to `UpdateAuditLogsRetention`
    * Made `UpdateAuditLogsRetention.retention_period_in_days` optional
    * Added enum `UpdateAuditLogsRetentionRetentionPeriod`
    * Added model `CreateItContact`
    * Added model `InviteItContact`
    * Added model `ItContact`
    * Added model `ItContactList`
    * Added model `ItContactListListMetadata`
    * Added enum `InviteItContactIntents`
    * Added service `OrganizationsItContacts`
  * **platform_teams**:
    * Added model `CreateTeam`
    * Added model `Team`
    * Added enum `TeamProductionState`
    * Added service `PlatformTeams`
  * **[sso](https://workos.com/docs/reference/sso)**:
    * Added model `TokenQuery`
    * Added enum `TokenQueryGrantType`
    * Added model `CreateConnectionKeyPair`
    * Added model `CreateConnectionSAMLOptions`
    * Added model `CreateConnectionOidcOptions`
    * Added model `CreateConnectionStandardAttributes`
    * Added model `CreateConnectionAttributeMaps`
    * Added model `CreateConnection`
    * Added model `PatchConnectionSAMLOptions`
    * Added model `PatchConnectionOidcOptions`
    * Added model `PatchConnectionStandardAttributes`
    * Added model `PatchConnectionAttributeMaps`
    * Added model `PatchConnection`
    * Added model `CreateSAMLIdpSigningCertificate`
    * Added model `SAMLIdpSigningCertificate`
    * Added model `SAMLIdpSigningCertificateList`
    * Added model `SAMLSpEncryptionCertificate`
    * Added model `SAMLSpEncryptionCertificateList`
    * Added model `SAMLSpSigningCertificate`
    * Added enum `CreateConnectionOidcOptionsIdTokenSignatureAlgorithm`
    * Added enum `PatchConnectionOidcOptionsIdTokenSignatureAlgorithm`
    * Added endpoint `POST /connections`
    * Added endpoint `GET /connections/{connectionId}/saml_idp_signing_certs`
    * Added endpoint `POST /connections/{connectionId}/saml_idp_signing_certs`
    * Added endpoint `DELETE /connections/{connectionId}/saml_idp_signing_certs/{certificateId}`
    * Added endpoint `GET /connections/{connectionId}/saml_sp_encryption_certs`
    * Added endpoint `POST /connections/{connectionId}/saml_sp_encryption_certs`
    * Added endpoint `DELETE /connections/{connectionId}/saml_sp_encryption_certs/{certificateId}`
    * Added endpoint `GET /connections/{connectionId}/saml_sp_signing_cert`
    * Added endpoint `POST /connections/{connectionId}/saml_sp_signing_cert`
    * Added endpoint `DELETE /connections/{connectionId}/saml_sp_signing_cert/{certificateId}`
    * Added endpoint `PATCH /connections/{id}`
    * Added model `TokenBody`
    * Added enum `TokenBodyGrantType`
    * Added enum `SSOGrantType`
    * Changed required status for parameter `SSO.token.code`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Added enum `CreateConnectionOidcOptionsTokenAuthenticationMethod`
    * Added enum `PatchConnectionOidcOptionsTokenAuthenticationMethod`
    * Added model `EmailCompletionSessionAuthenticateRequest`
    * Added model `CreateWaitlistEntry`
    * Added model `Waitlist`
    * Added model `WaitlistEntry`
    * Added enum `WaitlistEntryState`
    * Added enum `UserManagementWaitlistsState`
    * Added service `UserManagementWaitlists`
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Added `agent.instance.created` to `CreateWebhookEndpointEvents`
    * Added `agent.instance.deleted` to `CreateWebhookEndpointEvents`
    * Added `agent.instance.session.created` to `CreateWebhookEndpointEvents`
    * Added `agent.instance.session.revoked` to `CreateWebhookEndpointEvents`
    * Added `agent.instance.created` to `UpdateWebhookEndpointEvents`
    * Added `agent.instance.deleted` to `UpdateWebhookEndpointEvents`
    * Added `agent.instance.session.created` to `UpdateWebhookEndpointEvents`
    * Added `agent.instance.session.revoked` to `UpdateWebhookEndpointEvents`
    * Added `agent.blueprint.created` to `CreateWebhookEndpointEvents`
    * Added `agent.blueprint.deleted` to `CreateWebhookEndpointEvents`
    * Added `agent.blueprint.updated` to `CreateWebhookEndpointEvents`
    * Added `agent.blueprint.created` to `UpdateWebhookEndpointEvents`
    * Added `agent.blueprint.deleted` to `UpdateWebhookEndpointEvents`
    * Added `agent.blueprint.updated` to `UpdateWebhookEndpointEvents`

  **Fixes**
  * **[sso](https://workos.com/docs/reference/sso)**:
    * Changed request body of `SSO.token` from `TokenBody` to `TokenQuery`
    * Removed `DiscordOAuth` from `ConnectionType`
    * Removed `GrokOAuth` from `ConnectionType`
    * Removed `XOAuth` from `ConnectionType`
    * Removed `DiscordOAuth` from `ProfileConnectionType`
    * Removed `GrokOAuth` from `ProfileConnectionType`
    * Removed `XOAuth` from `ProfileConnectionType`
    * Removed `DiscordOAuth` from `ConnectionsConnectionType`
    * Removed `GrokOAuth` from `ConnectionsConnectionType`
    * Removed `XOAuth` from `ConnectionsConnectionType`
    * Changed request body of `SSO.token` from `TokenQuery` to `TokenBody`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Changed request body for `UserManagementAuthentication.authenticate`
    * Changed errors for endpoint `POST /user_management/authenticate`
    * Removed `DiscordOAuth` from `AuthenticateResponseAuthenticationMethod`
    * Removed `GrokOAuth` from `AuthenticateResponseAuthenticationMethod`
    * Removed `XOAuth` from `AuthenticateResponseAuthenticationMethod`
    * Removed `DiscordOAuth` from `UserIdentitiesGetItemProvider`
    * Removed `GrokOAuth` from `UserIdentitiesGetItemProvider`
    * Removed `XOAuth` from `UserIdentitiesGetItemProvider`
    * Changed errors for endpoint `DELETE /user_management/users/{id}`

* [#437](https://github.com/workos/workos-php/pull/437) fix(generated): regenerate from spec

  **Features**
  * **[agents](https://workos.com/docs/reference/agents)**:
    * Made `AgentBlueprintsCreateRequest.session_settings` optional
    * Added model `AgentTokenValidation`
    * Added model `AgentBlueprintsTokenValidateTokenRequest`
  * **agents_blueprints_tokens**:
    * Added endpoint `POST /agents/blueprints/{agent_blueprint_id}/tokens/validate`

## [9.2.0](https://github.com/workos/workos-php/compare/v9.1.0...v9.2.0) (2026-08-11)

* [#428](https://github.com/workos/workos-php/pull/428) feat(generated)!: regenerate from spec (2 changes)

  **⚠️ Breaking**
  * **[events](https://workos.com/docs/reference/events)**:
    * Changed required status for parameter `Events.list.events`

  **Features**
  * **[groups](https://workos.com/docs/reference/groups)**:
    * Added parameter `Groups.list.search`
  * **[connect](https://workos.com/docs/reference/workos-connect/standalone)**:
    * Added `client_id` to `ConnectedAccount`
    * Added `client_secret_last_4` to `ConnectedAccount`
    * Added `config` to `ConnectedAccount`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added `client_id` to `DataIntegrationsListResponseDataConnectedAccount`
    * Added `client_secret_last_4` to `DataIntegrationsListResponseDataConnectedAccount`
    * Added `config` to `DataIntegrationsListResponseDataConnectedAccount`
    * Changed errors for endpoint `POST /data-integrations/{slug}/credentials`
    * Made `CustomProviderDefinition.authorization_url` optional
    * Made `CustomProviderDefinition.token_url` optional
    * Added model `DataIntegrationsUpsertClientCredentialsRequest`
    * Added `client_credentials` to `CreateDataIntegrationAuthMethods`
    * Added endpoint `PUT /data-integrations/{slug}/client-credentials`
  * **[sso](https://workos.com/docs/reference/sso)**:
    * Added `XOAuth` to `ConnectionType`
    * Added `XOAuth` to `ProfileConnectionType`
    * Added `XOAuth` to `ConnectionsConnectionType`
    * Added `GrokOAuth` to `ConnectionType`
    * Added `GrokOAuth` to `ProfileConnectionType`
    * Added `GrokOAuth` to `ConnectionsConnectionType`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Changed errors for endpoint `DELETE /user_management/users/{id}`
    * Added `password_salt_position` to `CreateUser`
    * Added `password_salt_position` to `UpdateUser`
    * Made `RadarSmsChallengeCodeSessionAuthenticateRequest.verification_id` optional
    * Made `RadarSmsChallengeCodeSessionAuthenticateRequest.phone_number` optional
    * Added enum `CreateUserPasswordSaltPosition`
    * Added enum `UpdateUserPasswordSaltPosition`
    * Added `XOAuth` to `AuthenticateResponseAuthenticationMethod`
    * Added `XOAuth` to `UserIdentitiesGetItemProvider`
    * Added `GrokOAuth` to `AuthenticateResponseAuthenticationMethod`
    * Added `GrokOAuth` to `UserIdentitiesGetItemProvider`
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Added `agent.registration.refreshed` to `CreateWebhookEndpointEvents`
    * Added `agent.registration.refreshed` to `UpdateWebhookEndpointEvents`

  **Fixes**
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Changed the type of `DataIntegration.credentials`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Changed errors for endpoint `POST /user_management/authenticate`
    * Changed errors for endpoint `POST /user_management/users`
    * Changed errors for endpoint `PUT /user_management/users/{id}`

## [9.1.0](https://github.com/workos/workos-php/compare/v9.0.0...v9.1.0) (2026-07-29)

### Features

* **pkce:** Default clientId to the client's configured client ID ([#423](https://github.com/workos/workos-php/issues/423)) ([f65713b](https://github.com/workos/workos-php/commit/f65713b054f92d096ae3962c1a2e0bebbde64c7d))
* support for guzzle 8 ([#427](https://github.com/workos/workos-php/issues/427)) ([81c2384](https://github.com/workos/workos-php/commit/81c2384c544e2329ab5fb098dbf43f285488cb1e))

* [#425](https://github.com/workos/workos-php/pull/425) fix(generated): regenerate from spec

  **Features**
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added `config` to `DataIntegrationsGetDataIntegrationAuthorizeUrlRequest`
    * Added `client_credentials` to `DataIntegrationAuthMethods`
    * Added `client_credentials` to `DataIntegrationsListResponseDataAuthMethods`
    * Added `client_credentials` to `DataIntegrationsListResponseDataConnectedAccountAuthMethod`
    * Added `config` to Pipes models
  * **[connect](https://workos.com/docs/reference/workos-connect/standalone)**:
    * Added `client_credentials` to `ConnectedAccountAuthMethod`

  **Fixes**
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Changed errors for endpoint `POST /user_management/invitations`
    * Changed errors for endpoint `POST /user_management/invitations/{id}/resend`
    * Changed errors for endpoint `POST /user_management/magic_auth`
    * Changed errors for endpoint `POST /user_management/authenticate`

* [#426](https://github.com/workos/workos-php/pull/426) fix(generated): regenerate from spec

  **Fixes**
  * **[sso](https://workos.com/docs/reference/sso)**:
    * Removed `callback_endpoint` from `Connection`

## [9.0.0](https://github.com/workos/workos-php/compare/v8.1.0...v9.0.0) (2026-07-22)

### Miscellaneous Chores

* **deps:** update actions/cache action to v5.1.0 ([#419](https://github.com/workos/workos-php/issues/419)) ([d963179](https://github.com/workos/workos-php/commit/d9631791e928d45d1decf18ea24e250077482dae))
* prevent oagen generated files from being PR'ed ([26d03a0](https://github.com/workos/workos-php/commit/26d03a018e021962a4ac29c58f816a88a78865ad))
* scope SDK bot App token permissions ([293b5ef](https://github.com/workos/workos-php/commit/293b5ef84709f4bbe8048072bdaadd3f84abf514))

* [#420](https://github.com/workos/workos-php/pull/420) fix(generated): regenerate from spec

  **Features**
  * **[audit_logs](https://workos.com/docs/reference/audit-logs)**:
    * Added `expired` to `AuditLogExportState`

* [#421](https://github.com/workos/workos-php/pull/421) feat(generated)!: regenerate from spec (3 changes)

  **Features**
  * **agents**:
    * Added model `ClaimViewResponse`
    * Added model `ClaimViewResponseOrganization`
    * Added model `AgentAdminLinkClaimAttemptToExternalUserRequest`
    * Added model `AgentAdminLinkClaimAttemptToExternalUserRequestUser`
    * Added enum `ClaimViewResponseStatus`
    * Added endpoint `PATCH /agents/claims/attempts`
    * Added model `AgentRegistration`
    * Added model `AgentCredentialValidation`
    * Added model `AgentRegistrationAgentIdentity`
    * Added model `AgentRegistrationClaim`
    * Added model `AgentAdminValidateCredentialRequest`
    * Added model `AgentRegistrationClaimClaimCompletion`
    * Added enum `AgentRegistrationStatus`
    * Added enum `AgentRegistrationKind`
    * Added enum `AgentAdminValidateCredentialRequestType`
    * Added service `Agents`
  * **[api_keys](https://workos.com/docs/reference/authkit/api-keys)**:
    * Added `agent_registration_id` to `ApiKeyValidationResponse`
  * **[connect](https://workos.com/docs/reference/workos-connect/standalone)**:
    * Added enum `ApplicationsRegistrationTypes`
    * Added parameter `Applications.list.registration_types`
  * **[directory_sync](https://workos.com/docs/reference/directory-sync)**:
    * Added parameter `DirectoryUsers.list.idp_id`
    * Added parameter `DirectoryUsers.list.email`
  * **[organizations](https://workos.com/docs/reference/organization)**:
    * Added model `OrganizationAuthorizedConnectApplicationList`
    * Added model `OrganizationAuthorizedConnectApplicationListData`
    * Added model `OrganizationAuthorizedConnectApplicationListListMetadata`
    * Added service `OrganizationsAuthorizedApplications`
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added model `DataIntegrationInstallation`
    * Added `auth_methods` to `CreateDataIntegration`
    * Added `api_key` to `CreateDataIntegration`
    * Added `api_key` to `UpdateDataIntegration`
    * Added `auth_methods` to `DataIntegration`
    * Added `installation` to `DataIntegration`
    * Added enum `CreateDataIntegrationAuthMethods`
    * Added enum `DataIntegrationAuthMethods`
    * Added model `DataIntegrationCredentialsResponse`
    * Added model `DataIntegrationCredentialsResponseCredential`
    * Added model `DataIntegrationsUpsertApiKeyRequest`
    * Added model `DataIntegrationsVendCredentialsRequest`
    * Added enum `DataIntegrationCredentialsResponseError`
    * Added endpoint `PUT /data-integrations/{slug}/api-key`
    * Added endpoint `POST /data-integrations/{slug}/credentials`
  * **[sso](https://workos.com/docs/reference/sso)**:
    * Added parameter `SSO.authorize.prompt`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Added `ssha256` to `CreateUserPasswordHashType`
    * Added `ssha256` to `UpdateUserPasswordHashType`
    * Added endpoint `GET /user_management/radar_challenges/{id}`
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Added `agent.registration.revoked` to `CreateWebhookEndpointEvents`
    * Added `agent.registration.revoked` to `UpdateWebhookEndpointEvents`
    * Added `agent.registration.deleted` to `CreateWebhookEndpointEvents`
    * Added `agent.registration.deleted` to `UpdateWebhookEndpointEvents`
    * Added `radar.challenge_created` to `CreateWebhookEndpointEvents`
    * Added `radar.challenge_created` to `UpdateWebhookEndpointEvents`
    * Added `agent.registration.expired` to `CreateWebhookEndpointEvents`
    * Added `agent.registration.expired` to `UpdateWebhookEndpointEvents`
  * **[widgets](https://workos.com/docs/reference/widgets)**:
    * Made `WidgetSessionToken.organization_id` optional

* [#422](https://github.com/workos/workos-php/pull/422) feat(generated)!: regenerate from spec (5 changes)

  **⚠️ Breaking**
  * **[admin_portal](https://workos.com/docs/reference/admin-portal)**:
    * SDK surface change: Symbol "IntentOptions" was removed
  * **[connect](https://workos.com/docs/reference/workos-connect/standalone)**:
    * SDK surface change: Symbol "ConnectedAccountDto" was removed
  * **[organization_domains](https://workos.com/docs/reference/domain-verification)**:
    * SDK surface change: Symbol "DomainVerificationIntentOptions" was removed
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * SDK surface change: Symbol "DataIntegrationCredentialsDto" was removed
  * **[sso](https://workos.com/docs/reference/sso)**:
    * SDK surface change: Symbol "SSOIntentOptions" was removed

## [8.1.0](https://github.com/workos/workos-php/compare/v8.0.0...v8.1.0) (2026-07-06)

* [#416](https://github.com/workos/workos-php/pull/416) fix(generated): regenerate from spec

  **Features**
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Added model `UserRoleAssignmentSource`
    * Added `source` to `UserRoleAssignment`
    * Added enum `UserRoleAssignmentSourceType`
    * Added parameter `UserManagementAuthentication.authorize.max_age`
    * Added endpoint `GET /user_management/cors_origins`
    * Added endpoint `GET /user_management/redirect_uris`

  **Fixes**
  * Restore mistakenly removed CreateMagicAuth logic from previous release

## [8.0.0](https://github.com/workos/workos-php/compare/v7.3.0...v8.0.0) (2026-07-02)

* [#409](https://github.com/workos/workos-php/pull/409) fix(generated): regenerate from spec

  **Features**
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added model `DataIntegrationCredentialsResponse`
    * Added model `DataIntegrationCredentialsResponseCredential`
    * Added model `DataIntegrationsUpsertApiKeyRequest`
    * Added model `DataIntegrationsVendCredentialsRequest`
    * Added enum `DataIntegrationCredentialsResponseError`
    * Added endpoint `PUT /data-integrations/{slug}/api-key`
    * Added endpoint `POST /data-integrations/{slug}/credentials`

* [#411](https://github.com/workos/workos-php/pull/411) feat(generated)!: regenerate from spec (1 change)

  **⚠️ Breaking**
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Removed model `SessionReauthenticated`
    * Removed model `SessionReauthenticatedData`
    * Removed model `SessionReauthenticatedDataImpersonator`
    * Removed enum `SessionReauthenticatedDataAuthMethod`
    * Removed enum `SessionReauthenticatedDataStatus`

  **Features**
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Added `agent.registration.created` to `CreateWebhookEndpointEvents`
    * Added `agent.registration.claim.attempt.created` to `CreateWebhookEndpointEvents`
    * Added `agent.registration.claim.completed` to `CreateWebhookEndpointEvents`
    * Added `agent.registration.credential.issued` to `CreateWebhookEndpointEvents`
    * Added `agent.registration.organization.switched` to `CreateWebhookEndpointEvents`
    * Added `authentication.reauthentication_succeeded` to `CreateWebhookEndpointEvents`
    * Added `agent.registration.created` to `UpdateWebhookEndpointEvents`
    * Added `agent.registration.claim.attempt.created` to `UpdateWebhookEndpointEvents`
    * Added `agent.registration.claim.completed` to `UpdateWebhookEndpointEvents`
    * Added `agent.registration.credential.issued` to `UpdateWebhookEndpointEvents`
    * Added `agent.registration.organization.switched` to `UpdateWebhookEndpointEvents`
    * Added `authentication.reauthentication_succeeded` to `UpdateWebhookEndpointEvents`
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Added `session.reauthenticated` to `CreateWebhookEndpointEvents`
    * Added `session.reauthenticated` to `UpdateWebhookEndpointEvents`
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Added `pipes.connected_account.connection_failed` to `CreateWebhookEndpointEvents`
    * Added `pipes.connected_account.connection_failed` to `UpdateWebhookEndpointEvents`
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Added model `UserRoleAssignmentSource`
    * Added `source` to `UserRoleAssignment`
    * Added enum `UserRoleAssignmentSourceType`
    * Added parameter `UserManagementAuthentication.authorize.max_age`
    * Added endpoint `GET /user_management/cors_origins`
    * Added endpoint `GET /user_management/redirect_uris`
  * **[audit_logs](https://workos.com/docs/reference/audit-logs)**:
    * Changed the format of `AuditLogExportCreation.range_start`
    * Changed the format of `AuditLogExportCreation.range_end`
  * **[audit_logs](https://workos.com/docs/reference/audit-logs)**:
    * Added `expired` to `AuditLogExportState`

  **Fixes**
  * **[admin_portal](https://workos.com/docs/reference/admin-portal)**:
    * Removed `intent_options` from `GenerateLink`
  * **[webhooks](https://workos.com/docs/reference/webhooks)**:
    * Removed `session.reauthenticated` from `CreateWebhookEndpointEvents`
    * Removed `session.reauthenticated` from `UpdateWebhookEndpointEvents`

* [#413](https://github.com/workos/workos-php/pull/413) feat(generated): regenerate from spec (1 change)

  **Features**
  * **[pipes](https://workos.com/docs/reference/pipes)**:
    * Added model `DataIntegrationCredentialsDto`
    * Added model `CustomProviderDefinition`
    * Added model `CreateDataIntegration`
    * Added model `UpdateCustomProviderDefinition`
    * Added model `UpdateDataIntegration`
    * Added model `DataIntegration`
    * Added model `DataIntegrationList`
    * Added model `DataIntegrationListListMetadata`
    * Added model `DataIntegrationCredential`
    * Added model `DataIntegrationCustomProvider`
    * Added enum `DataIntegrationCredentialsType`
    * Added enum `CustomProviderDefinitionAuthenticateVia`
    * Added enum `UpdateCustomProviderDefinitionAuthenticateVia`
    * Added enum `DataIntegrationState`
    * Added enum `DataIntegrationCredentialType`
    * Added enum `DataIntegrationCustomProviderAuthenticateVia`
    * Added endpoint `GET /data-integrations`
    * Added endpoint `POST /data-integrations`
    * Added endpoint `GET /data-integrations/{slug}`
    * Added endpoint `PUT /data-integrations/{slug}`
    * Added endpoint `DELETE /data-integrations/{slug}`
    * Added endpoint `POST /user_management/users/{user_id}/connected_accounts/{slug}`
    * Added endpoint `PUT /user_management/users/{user_id}/connected_accounts/{slug}`

* [#414](https://github.com/workos/workos-php/pull/414) feat(generated): regenerate from spec (2 changes)

  **Features**
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Added model `SendRadarSmsChallenge`
    * Added model `SendRadarSmsChallengeResponse`
    * Added model `UrnWorkosOAuthGrantTypeRadarEmailChallengeCodeSessionAuthenticateRequest`
    * Added model `UrnWorkosOAuthGrantTypeRadarSmsChallengeCodeSessionAuthenticateRequest`
    * Added model `MagicAuthSendMagicAuthCodeAndReturnResponse`
    * Added model `UserCreateResponse`
    * Added `ip_address` to `CreateMagicCodeAndReturn`
    * Added `user_agent` to `CreateMagicCodeAndReturn`
    * Added `radar_auth_attempt_id` to `CreateMagicCodeAndReturn`
    * Added `signals_id` to `CreateMagicCodeAndReturn`
    * Added `ip_address` to `CreateUser`
    * Added `user_agent` to `CreateUser`
    * Added `signals_id` to `CreateUser`
    * Added `signals_id` to `AuthorizationCodeSessionAuthenticateRequest`
    * Added `signals_id` to `PasswordSessionAuthenticateRequest`
    * Added `radar_auth_attempt_id` to `PasswordSessionAuthenticateRequest`
    * Added `radar_auth_attempt_id` to `UrnWorkosOAuthGrantTypeMagicAuthCodeSessionAuthenticateRequest`
    * Added endpoint `POST /user_management/radar_challenges`
  * **[radar](https://workos.com/docs/reference/radar)**:
    * Added `signals_id` to `RadarStandaloneAssessRequest`

  **Fixes**
  * **[user_management](https://workos.com/docs/reference/authkit/user)**:
    * Changed request body for `UserManagementAuthentication.authenticate`
    * Changed response of `UserManagementUsers.create` from `User` to `UserCreateResponse`
    * Changed response of `UserManagementMagicAuth.sendMagicAuthCodeAndReturn` from `MagicAuth` to `MagicAuthSendMagicAuthCodeAndReturnResponse`

## [7.3.0](https://github.com/workos/workos-php/compare/v7.2.0...v7.3.0) (2026-06-30)

* [#405](https://github.com/workos/workos-php/pull/405) fix(generated): regenerate from spec

  **Fixes**
  * **[organization_membership](https://workos.com/docs/reference/authkit/organization-membership)**:
    * Added `roles` to organization membership models

## [7.2.0](https://github.com/workos/workos-php/compare/v7.1.0...v7.2.0) (2026-06-18)

### Bug Fixes

* Fix empty body serializing as JSON array instead of object ([#403](https://github.com/workos/workos-php/issues/403)) ([29d0099](https://github.com/workos/workos-php/commit/29d0099fc05bae3860a40cb8cf2db9b4cc05cc0f))


### Miscellaneous Chores

* commit publishing fixes ([c7ba478](https://github.com/workos/workos-php/commit/c7ba47825e20a91cdc40d00cb001ccee94aba288))

- [#401](https://github.com/workos/workos-php/pull/401) feat(generated)!: regenerate from spec (11 changes)

  **⚠️ Breaking**
  - **[pipes](https://workos.com/docs/reference/pipes)**:
    - SDK surface change: `Pipes.createDataIntegrationToken` was renamed to `Pipes.getAccessToken`

  **Features**
  - **[authorization](https://workos.com/docs/reference/fga)**:
    - Added model `ReplaceGroupRoleAssignmentEntry`
    - Added model `ReplaceGroupRoleAssignments`
    - Added model `DeleteGroupRoleAssignmentsByCriteria`
    - Added endpoint `POST /authorization/groups/{group_id}/role_assignments`
    - Added endpoint `PUT /authorization/groups/{group_id}/role_assignments`
    - Added endpoint `DELETE /authorization/groups/{group_id}/role_assignments`
    - Added endpoint `GET /authorization/groups/{group_id}/role_assignments/{role_assignment_id}`
    - Added endpoint `DELETE /authorization/groups/{group_id}/role_assignments/{role_assignment_id}`
  - **[client](https://workos.com/docs/reference)**:
    - Added model `ClientApiToken`
    - Added model `ClientApiTokenResponse`
    - Added service `Client`
  - **[connect](https://workos.com/docs/reference/workos-connect/standalone)**:
    - Added `auth_method` to `ConnectedAccount`
    - Added `api_key_last_4` to `ConnectedAccount`
    - Added enum `ConnectedAccountAuthMethod`
  - **[groups](https://workos.com/docs/reference/groups)**:
    - Added model `CreateGroupRoleAssignment`
    - Added model `GroupRoleAssignment`
    - Added model `GroupRoleAssignmentList`
    - Added model `GroupRoleAssignmentResource`
  - **[organization_membership](https://workos.com/docs/reference/authkit/organization-membership)**:
    - Added model `UserOrganizationMembershipList`
    - Added model `UserOrganizationMembershipListListMetadata`
  - **[pipes](https://workos.com/docs/reference/pipes)**:
    - Added model `DataIntegrationCredentials`
    - Added model `DataIntegrationConfigurationResponse`
    - Added model `DataIntegrationConfigurationListResponse`
    - Added model `ConfigureDataIntegrationBody`
    - Added `auth_methods` to `DataIntegrationsListResponseData`
    - Added `auth_method` to `DataIntegrationsListResponseDataConnectedAccount`
    - Added `api_key_last_4` to `DataIntegrationsListResponseDataConnectedAccount`
    - Added enum `DataIntegrationCredentialsCredentialsType`
    - Added enum `DataIntegrationsListResponseDataAuthMethods`
    - Added enum `DataIntegrationsListResponseDataConnectedAccountAuthMethod`
    - Added service `PipesProvider`
  - **[user_management](https://workos.com/docs/reference/authkit/user)**:
    - Added model `UserInviteList`
    - Added model `UserInviteListListMetadata`
    - Made `AuthorizationCodeSessionAuthenticateRequest.client_secret` optional
    - Made `RefreshTokenSessionAuthenticateRequest.client_secret` optional
  - **[widgets](https://workos.com/docs/reference/widgets)**:
    - Added `widgets:pipes:manage` to `WidgetSessionTokenScopes`

  **Fixes**
  - **[organization_membership](https://workos.com/docs/reference/authkit/organization-membership)**:
    - Changed response of `UserManagementOrganizationMembership.list` from `UserOrganizationMembership` to `UserOrganizationMembershipList`
  - **[user_management](https://workos.com/docs/reference/authkit/user)**:
    - Changed response of `UserManagementInvitations.list` from `UserInvite` to `UserInviteList`

## [7.1.0](https://github.com/workos/workos-php/compare/v7.0.1...v7.1.0) (2026-06-17)

### Miscellaneous Chores

* **deps:** update github actions non-major ([#398](https://github.com/workos/workos-php/issues/398)) ([79fc78c](https://github.com/workos/workos-php/commit/79fc78c82457f6735e580b348355e0dfe412ef62))

- [#397](https://github.com/workos/workos-php/pull/397) feat(generated)!: regenerate from spec (5 changes)

  **⚠️ Breaking**
  - **[api_keys](https://workos.com/docs/reference/authkit/api-keys)**:
    - Made `expires_at` required in API key models
  - **[directory_sync](https://workos.com/docs/reference/directory-sync)**:
    - Removed model `DsyncDeactivated`
    - Removed model `DsyncDeactivatedData`
    - Removed model `DsyncDeactivatedDataDomain`
    - Removed enum `DsyncDeactivatedDataType`
    - Removed enum `DsyncDeactivatedDataState`
  - **[radar](https://workos.com/docs/reference/radar)**:
    - Removed `domain_sign_up_rate_limit` from `RadarStandaloneResponseControl`
  - **[user_management](https://workos.com/docs/reference/authkit/user)**:
    - Removed `return_to` from `RevokeSession`

  **Features**
  - **[api_keys](https://workos.com/docs/reference/authkit/api-keys)**:
    - Added model `ExpireApiKey`
    - Added model `ApiKeyUpdated`
    - Added model `ApiKeyUpdatedData`
    - Added model `ApiKeyUpdatedDataOwner`
    - Added model `UserApiKeyUpdatedDataOwner`
    - Added model `ApiKeyUpdatedDataPreviousAttribute`
    - Added endpoint `POST /api_keys/{id}/expire`
  - **[audit_logs](https://workos.com/docs/reference/audit-logs)**:
    - Added `Snowflake` to `AuditLogConfigurationLogStreamType`
  - **[connect](https://workos.com/docs/reference/workos-connect/standalone)**:
    - Added `name` to `UserObject`
  - **[directory_sync](https://workos.com/docs/reference/directory-sync)**:
    - Added model `DsyncTokenCreated`
    - Added model `DsyncTokenCreatedData`
    - Added model `DsyncTokenRevoked`
    - Added model `DsyncTokenRevokedData`
  - **[user_management](https://workos.com/docs/reference/authkit/user)**:
    - Added `name` to user management models
  - **[webhooks](https://workos.com/docs/reference/webhooks)**:
    - Added `api_key.updated` to `CreateWebhookEndpointEvents`
    - Added `api_key.updated` to `UpdateWebhookEndpointEvents`

## [7.0.1](https://github.com/workos/workos-php/compare/v7.0.0...v7.0.1) (2026-05-28)


### Bug Fixes

* renamed misleading Object to VaultObject ([c7cef60](https://github.com/workos/workos-php/commit/c7cef60df1e19e8664b3713b07ac44c5a491a5a7))
* **renovate:** explicitly enable minor and patch updates ([#393](https://github.com/workos/workos-php/issues/393)) ([e1705f1](https://github.com/workos/workos-php/commit/e1705f1d0b6cadf84f5a540673b59868d4b82fec))
* **sdk:** omit defaulted screen_hint from auth URLs ([#396](https://github.com/workos/workos-php/issues/396)) ([d583c7c](https://github.com/workos/workos-php/commit/d583c7ce64920da86153fe19c0e8b5f3a1069604))

## [7.0.0](https://github.com/workos/workos-php/compare/v6.0.2...v7.0.0) (2026-05-26)

### Miscellaneous Chores

* **deps:** update googleapis/release-please-action action to v5 ([#389](https://github.com/workos/workos-php/issues/389)) ([f973f21](https://github.com/workos/workos-php/commit/f973f21cccdddbf1a22feae7db4f91b95be59173))
* **deps:** update shivammathur/setup-php action to v2.37.0 ([#388](https://github.com/workos/workos-php/issues/388)) ([f9e113f](https://github.com/workos/workos-php/commit/f9e113fbfc5842895b65ce80cde67be392c34ec1))
* use shared workos/renovate-config preset ([99aad6c](https://github.com/workos/workos-php/commit/99aad6c4cbb3c3f2267849fe09f72491da026eaf))

* [#392](https://github.com/workos/workos-php/pull/392) feat(generated)!: regenerate from spec (10 changes)

  **⚠️ Breaking**
  * **user_management:** Remove organization membership methods from UserManagement service
    * Removed `listOrganizationMemberships`, `createOrganizationMembership`, `getOrganizationMembership`, `updateOrganizationMembership`, `deleteOrganizationMembership`, `deactivateOrganizationMembership`, and `reactivateOrganizationMembership` methods
    * These methods have been moved to the new `OrganizationMembershipService`
    * Change to `getAuthorizationUrl()` parameter `screenHint` from `UserManagementAuthenticationScreenHint` to `RadarStandaloneAssessRequestAction` type
    * Removed `UserManagementAuthenticationScreenHint` enum
  * **user_management:** Remove `UserManagementOrganizationMembershipGroups` service
    * Removed `$workos->userManagementOrganizationMembershipGroups()` accessor
    * `listOrganizationMembershipGroups()` has been moved to the new `OrganizationMembershipService`
  * **radar:** Remove device fingerprint and bot score from RadarStandaloneAssessRequest
    * Removed `deviceFingerprint` parameter from `Radar.createAttempt()` method
    * Removed `botScore` parameter from `Radar.createAttempt()` method
    * Removed `deviceFingerprint` and `botScore` fields from `RadarStandaloneAssessRequest` model
    * Removed deprecated enum values from `RadarStandaloneAssessRequestAction`: `Login`, `Signup`, `SignUp2`, `SignUp3`, `SignIn2`, `SignIn3`
    * Changed enum values in `RadarStandaloneAssessRequestAction`: `SignUp` from 'sign up' to 'sign-up', `SignIn` from 'sign in' to 'sign-in'
    * Removed enum values from `RadarStandaloneResponseControl`: `CredentialStuffing`, `IpSignUpRateLimit`
  * **radar:** Rename Radar list enums
    * Renamed `RadarAction` to `RadarListAction`
    * Renamed `RadarType` to `RadarListType`
  * **audit_logs:** Rename audit log models for consistency
    * Renamed `AuditLogActionJson` to `AuditLogAction`
    * Renamed `AuditLogExportJson` to `AuditLogExport`
    * Renamed `AuditLogExportJsonState` to `AuditLogExportState`
    * Renamed `AuditLogSchemaJson` to `AuditLogSchema`
    * Renamed `AuditLogSchemaJsonActor` to `AuditLogSchemaActorInput`
    * Renamed `AuditLogSchemaJsonTarget` to `AuditLogSchemaTargetInput`
    * Renamed `AuditLogsRetentionJson` to `AuditLogsRetention`
    * `createSchema()` method parameter types changed: `AuditLogSchemaActor` → `AuditLogSchemaActorInput`, `AuditLogSchemaTarget` → `AuditLogSchemaTargetInput`
  * **webhooks:** Rename webhook endpoint models and update status field type
    * Renamed `WebhookEndpointJson` to `WebhookEndpoint`
    * Renamed `WebhookEndpointJsonStatus` to `WebhookEndpointStatus`
    * Changed `UpdateWebhookEndpoint.status` field type from `WebhookEndpointJsonStatus` to `WebhookEndpointStatus`
    * Updated webhook event enums: added `PIPES_CONNECTED_ACCOUNT_CONNECTED`, `PIPES_CONNECTED_ACCOUNT_DISCONNECTED`, `PIPES_CONNECTED_ACCOUNT_REAUTHORIZATION_NEEDED` events
  * **authorization:** Update Authorization API with new filters and remove search parameter
    * Added `resourceId`, `resourceExternalId`, `resourceTypeSlug` filter parameters to `listRoleAssignments()`
    * Added `roleSlug` filter parameter to `listRoleAssignmentsForResourceByExternalId()` and `listRoleAssignmentsForResource()`
    * Removed `search` parameter from `listResources()` method
  * **vault:** Replace hand-maintained `WorkOS\Vault` class with generated `WorkOS\Service\Vault`
    * The old `WorkOS\Vault` class (`lib/Vault.php`) with client-side encrypt/decrypt helpers has been removed
    * `$workos->vault()` now returns `WorkOS\Service\Vault` with a different API surface
    * New generated methods: `createDataKey()`, `createDecrypt()`, `createRekey()`, `listKv()`, `createKv()`, `getName()`, `getKv()`, `updateKv()`, `deleteKv()`, `listKvMetadata()`, `listKvVersions()`

  **Features**
  * **organization_membership:** Introduce OrganizationMembershipService with membership and group operations
    * New service `OrganizationMembershipService` with methods: `listOrganizationMemberships()`, `createOrganizationMembership()`, `getOrganizationMembership()`, `updateOrganizationMembership()`, `deleteOrganizationMembership()`, `deactivateOrganizationMembership()`, `reactivateOrganizationMembership()`, and `listOrganizationMembershipGroups()`
    * Accessible via `$workos->organizationMembership()`
    * Replaces functionality previously in `UserManagement` and `UserManagementOrganizationMembershipGroups` services
  * **vault:** Add new Vault service for encrypted key-value storage
    * New `Vault` service with methods: `createDataKey()`, `createDecrypt()`, `createRekey()`, `listKv()`, `createKv()`, `getName()`, `getKv()`, `updateKv()`, `deleteKv()`, `listKvMetadata()`, and `listKvVersions()`
    * Support for encrypted object storage and management with key rotation
    * New models: `CreateDataKeyResponse`, `DecryptResponse`, `ObjectMetadata`, `ObjectModel`, `ObjectSummary`, `ObjectWithoutValue`, `ObjectVersion`, `VersionListResponse`
    * New enum: `VaultOrder` for sort direction
    * Accessible via `$workos->vault()`
  * **api_keys:** Add expires_at field to API key models and creation methods
    * Added `expires_at` field to `ApiKey`, `OrganizationApiKey`, `OrganizationApiKeyWithValue`, `UserApiKey`, `UserApiKeyWithValue` models
    * Added `expires_at` field to `ApiKeyCreatedData` and `ApiKeyRevokedData` event data models
    * Added optional `expiresAt` parameter to `createOrganizationApiKey()` and `createUserApiKey()` methods
    * Support for setting API key expiration timestamps
  * **applications:** Update ApplicationCredentialsListItem and NewConnectApplicationSecret field types
    * Changed `ApplicationCredentialsListItem.lastUsedAt` field type from `?string` to `?\DateTimeImmutable`
    * Changed `NewConnectApplicationSecret.lastUsedAt` field type from `?string` to `?\DateTimeImmutable`
  * **pipes:** Add connected account event models and related types
    * New models for pipe events: `PipeConnectedAccount`, `PipesConnectedAccountConnected`, `PipesConnectedAccountDisconnected`, `PipesConnectedAccountReauthorizationNeeded`
    * New enum: `PipeConnectedAccountState` with values `connected` and `needs_reauthorization`
    * Support for monitoring data integration connection status changes

## [6.0.2](https://github.com/workos/workos-php/compare/v6.0.1...v6.0.2) (2026-05-11)


### Bug Fixes

* harden JWT signature verification and URL path encoding ([#386](https://github.com/workos/workos-php/issues/386)) ([aa64119](https://github.com/workos/workos-php/commit/aa6411916fd2d70ce043085bcc9f4ba21e9e85eb))

## [6.0.1](https://github.com/workos/workos-php/compare/6.0.0...v6.0.1) (2026-05-07)


### Bug Fixes

* Preserve full error response body on ApiException ([#385](https://github.com/workos/workos-php/issues/385)) ([57052ab](https://github.com/workos/workos-php/commit/57052ab3d844beb35d5088fb55beca79bf2d752f))


### Miscellaneous Chores

* **release:** include v prefix in tags ([5517b8b](https://github.com/workos/workos-php/commit/5517b8b9acd404cc987db61fb5ed26405cf1eb0d))

## [6.0.0](https://github.com/workos/workos-php/compare/5.2.1...6.0.0) (2026-05-06)


### ⚠ BREAKING CHANGES

* **user_management:** Add user API keys and update ordering enum
* **api_keys:** Restructure API key models and rename ordering enum
* **vault:** Rename BYOK key provider enum and add vault key deleted event
* **authorization:** Rename RoleAssignment to UserRoleAssignment

### Features

* Add API docs generation and llms.txt index ([#382](https://github.com/workos/workos-php/issues/382)) ([ae03f03](https://github.com/workos/workos-php/commit/ae03f03a671b5ec9ec1d569457c96dca9aca6cc7))
* **api_keys:** Restructure API key models and rename ordering enum ([1bb2fe4](https://github.com/workos/workos-php/commit/1bb2fe4ba91575bc0db7eb056fd48f10c6653be1))
* **authorization:** Rename EventsOrder to PaginationOrder ([1bb2fe4](https://github.com/workos/workos-php/commit/1bb2fe4ba91575bc0db7eb056fd48f10c6653be1))
* **authorization:** Rename RoleAssignment to UserRoleAssignment ([1bb2fe4](https://github.com/workos/workos-php/commit/1bb2fe4ba91575bc0db7eb056fd48f10c6653be1))
* **directory_sync:** Add name field to directory users ([1bb2fe4](https://github.com/workos/workos-php/commit/1bb2fe4ba91575bc0db7eb056fd48f10c6653be1))
* **sso:** Add full name support to user profiles ([1bb2fe4](https://github.com/workos/workos-php/commit/1bb2fe4ba91575bc0db7eb056fd48f10c6653be1))
* **user_management:** Add user API keys and update ordering enum ([1bb2fe4](https://github.com/workos/workos-php/commit/1bb2fe4ba91575bc0db7eb056fd48f10c6653be1))
* **user_management:** Add user context to organization memberships ([1bb2fe4](https://github.com/workos/workos-php/commit/1bb2fe4ba91575bc0db7eb056fd48f10c6653be1))
* **vault:** Rename BYOK key provider enum and add vault key deleted event ([1bb2fe4](https://github.com/workos/workos-php/commit/1bb2fe4ba91575bc0db7eb056fd48f10c6653be1))


### Bug Fixes

* **ci:** install composer deps before building docs ([8f439e3](https://github.com/workos/workos-php/commit/8f439e3283f7f51cbe883f0871a28dc3142e6c9f))
* **events:** Add admin_portal to actor source enum ([1bb2fe4](https://github.com/workos/workos-php/commit/1bb2fe4ba91575bc0db7eb056fd48f10c6653be1))

## [5.2.1](https://github.com/workos/workos-php/compare/5.2.0...5.2.1) (2026-04-28)


### Bug Fixes

* **generated:** Add default values to optional object fields ([#376](https://github.com/workos/workos-php/issues/376)) ([1597af6](https://github.com/workos/workos-php/commit/1597af675fac63b5a309e163145e175f48b056dc))

## [5.2.0](https://github.com/workos/workos-php/compare/5.1.0...5.2.0) (2026-04-27)


### Features

* Add script/setup for pre-generation dependency installation ([edc2543](https://github.com/workos/workos-php/commit/edc25438e11031062f5458d4e183c4baaa77d4fb))
* surface error metadata from API responses ([#369](https://github.com/workos/workos-php/issues/369)) ([ece118b](https://github.com/workos/workos-php/commit/ece118b00a537f0b0b54161c2dafe106ff76ab13))


### Bug Fixes

* **generated:** update generated SDK from spec changes ([#372](https://github.com/workos/workos-php/issues/372)) ([0ee912a](https://github.com/workos/workos-php/commit/0ee912aeb14fb9e150aa1016b3b12a8cef5f48f5))

## [5.1.0](https://github.com/workos/workos-php/compare/5.0.3...5.1.0) (2026-04-20)


### Features

* add group, pipes, and authorization additive API support ([#367](https://github.com/workos/workos-php/issues/367)) ([c90a5d6](https://github.com/workos/workos-php/commit/c90a5d6ecaa887da7d0f5437269850f272cc5ba6))


### Bug Fixes

* redesign authorization resource targeting and default order handling ([b435ced](https://github.com/workos/workos-php/commit/b435cedbbaf7a2cf0bd2ef964e065de78e272750))
* Remove extractVersion from matchUpdateTypes rules ([#365](https://github.com/workos/workos-php/issues/365)) ([f4ad142](https://github.com/workos/workos-php/commit/f4ad142094c280ea57da9542d422c522dbee99bf))
* type tweaks ([780ee85](https://github.com/workos/workos-php/commit/780ee85f4bb338695196b4b5ea0073ec572d323c))


### Miscellaneous Chores

* **deps:** update minor and patch updates ([#361](https://github.com/workos/workos-php/issues/361)) ([7e439f7](https://github.com/workos/workos-php/commit/7e439f70afca166b64041ef218153f935de77c9d))

## [5.0.3](https://github.com/workos/workos-php/compare/5.0.2...5.0.3) (2026-04-14)


### Bug Fixes

* build redirect endpoint URLs locally instead of making HTTP requests ([#358](https://github.com/workos/workos-php/issues/358)) ([eae3949](https://github.com/workos/workos-php/commit/eae39490c79b2ab921d479a5b2686946b61a7b24))
* **docs:** add `[@throws](https://github.com/throws)` to PHPDoc when appropriate ([#360](https://github.com/workos/workos-php/issues/360)) ([ed68872](https://github.com/workos/workos-php/commit/ed68872bce0c62486f05890e464b1f8adfbdb6de))

## [5.0.2](https://github.com/workos/workos-php/compare/5.0.1...5.0.2) (2026-04-14)


### Bug Fixes

* slight rename ([496f75b](https://github.com/workos/workos-php/commit/496f75b3d1034d1dd68fb55eeb88333ec020b809))


### Miscellaneous Chores

* mark non-spec service accessors with `@oagen-ignore-start/end` ([#354](https://github.com/workos/workos-php/issues/354)) ([084d0d1](https://github.com/workos/workos-php/commit/084d0d125f7f7cfcf0cbc9530063009831c303a1))

## [5.0.1](https://github.com/workos/workos-php/compare/5.0.0...5.0.1) (2026-04-13)


### Bug Fixes

* add default User-Agent header and optional override ([#352](https://github.com/workos/workos-php/issues/352)) ([8e202db](https://github.com/workos/workos-php/commit/8e202db6920a4cd918ebbea44fd8006916968c1f))
* one more regen ([44906fd](https://github.com/workos/workos-php/commit/44906fdbf2263b9b7b8c075636d12bf2540064f8))

## [5.0.0](https://github.com/workos/workos-php/compare/4.32.0...5.0.0) (2026-04-13)

### Top-Level Notices

* v5 is a major SDK redesign centered on an instantiated `WorkOS` client with service accessors like `$workos->sso()`, `$workos->userManagement()`, and `$workos->authorization()`. Direct use of many legacy top-level service classes and transport internals has been removed or renamed.
* The minimum runtime is now PHP 8.2. The SDK now depends on `guzzlehttp/guzzle:^7`, `paragonie/halite:^5.1`, and `ext-curl:^8.2`.
* Responses and resources are now typed, generated models, pagination now uses `PaginatedResponse`, and named arguments are strongly recommended because many method signatures changed in v5.
* The v5 release also expands and reorganizes the SDK surface across areas like Authorization, Audit Logs, Feature Flags, Organization Domains, Connect, Events, Pipes, Radar, API Keys, Session Manager, PKCE, Webhooks, and Vault helpers.

### Migration Guide

* For upgrade steps, renamed APIs, and side-by-side examples for moving from v4 to v5, see [V5_MIGRATION_GUIDE](docs/V5_MIGRATION_GUIDE.md).

## [4.32.0](https://github.com/workos/workos-php/compare/4.31.0...4.32.0) (2026-03-09)


### Features

* Add accept invitation endpoint ([#343](https://github.com/workos/workos-php/issues/343)) ([36e9322](https://github.com/workos/workos-php/commit/36e93227cda5e81211bec2fad27a46b74dbc7ab0))


### Bug Fixes

* listEnvironmentRoles should not use PaginatedResource ([#341](https://github.com/workos/workos-php/issues/341)) ([52f0602](https://github.com/workos/workos-php/commit/52f0602921c4e985c281ad13d67b0a24e4db176c))

## [4.31.0](https://github.com/workos/workos-php/compare/4.30.1...4.31.0) (2026-03-06)


### Features

* Add directoryManaged to OrganizationMembership ([#334](https://github.com/workos/workos-php/issues/334)) ([1451af1](https://github.com/workos/workos-php/commit/1451af14f8429a3e23b0527ca2c1f6223f023add))
* Add RBAC environment roles API support ([#338](https://github.com/workos/workos-php/issues/338)) ([31fb41d](https://github.com/workos/workos-php/commit/31fb41da7435a03c1c1f416fd2f1bc5379bebf7c))
* Add RBAC permissions API support ([#337](https://github.com/workos/workos-php/issues/337)) ([dd7dca2](https://github.com/workos/workos-php/commit/dd7dca27d24424f632a78eb366d9bf51f3276409))
* **api:** Return state field for directory users ([#27](https://github.com/workos/workos-php/issues/27)) ([250887e](https://github.com/workos/workos-php/commit/250887e7fd33451f8a93b1b1335c72fa0555d7c3))
* Introduce a dedicated PaginatedResource object ([#316](https://github.com/workos/workos-php/issues/316)) ([a3ccfde](https://github.com/workos/workos-php/commit/a3ccfde78b5957313b25e5a66965ba993bcc0fba))
* **workos-php:** Add `connection` to `getAuthorizationUrl` ([#29](https://github.com/workos/workos-php/issues/29)) ([ade7019](https://github.com/workos/workos-php/commit/ade7019c5549a91bab0021420bcc9115eefeabee))


### Bug Fixes

* correct return types ([#340](https://github.com/workos/workos-php/issues/340)) ([0e9fb95](https://github.com/workos/workos-php/commit/0e9fb9517955c4348c99ec9a0f735a2990df9e12))
* update renovate rules ([#330](https://github.com/workos/workos-php/issues/330)) ([b6f9006](https://github.com/workos/workos-php/commit/b6f90064962258712971cd226718d34aa74f0c83))


### Miscellaneous Chores

* Add DX as Codeowners ([#335](https://github.com/workos/workos-php/issues/335)) ([5317c50](https://github.com/workos/workos-php/commit/5317c50746ccb6b59d75bcc982ef3396f687a394))
* **deps:** update actions/cache action to v5 ([#321](https://github.com/workos/workos-php/issues/321)) ([533ffa6](https://github.com/workos/workos-php/commit/533ffa67e1084c0e11b8071cc3185aac28f918a9))
* Pin GitHub Actions ([#332](https://github.com/workos/workos-php/issues/332)) ([8a1cc20](https://github.com/workos/workos-php/commit/8a1cc200e1ad06cde17e27a4ebab4a3fe9fe24b6))
