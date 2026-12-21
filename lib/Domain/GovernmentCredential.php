<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain;

use DomainException;

/**
 * Rules of a government API credential, without storage.
 *
 * Kinds: rfb_integra (Receita Federal, Receita Integra OAuth2 client used by
 * the CBS assisted assessment) and cgibs (Comitê Gestor do IBS). Both are a
 * client id and a client secret generated in the government portal by the
 * company's representative; neither is the e-CNPJ certificate. One credential
 * per kind and environment. The secret is bound to the client id it was saved
 * with, so a new client id must come with its own secret.
 */
final class GovernmentCredential {
	public const KINDS = ['rfb_integra', 'cgibs'];

	/** @throws DomainException invalid_credential_kind */
	public static function kind(string $kind): string {
		if (!in_array($kind, self::KINDS, true)) {
			throw new DomainException('invalid_credential_kind');
		}
		return $kind;
	}

	/** @throws DomainException invalid_environment */
	public static function environment(string $environment): string {
		if (!in_array($environment, FiscalProfile::ENVIRONMENTS, true)) {
			throw new DomainException('invalid_environment');
		}
		return $environment;
	}

	/** @throws DomainException invalid_client_id */
	public static function clientId(string $clientId): string {
		$clientId = trim($clientId);
		if (preg_match('/^[\x21-\x7E]{1,128}$/D', $clientId) !== 1) {
			throw new DomainException('invalid_client_id');
		}
		return $clientId;
	}

	/** @throws DomainException invalid_client_secret */
	public static function clientSecret(#[\SensitiveParameter] string $secret): string {
		if (preg_match('/^[\x21-\x7E]{1,1024}$/D', $secret) !== 1) {
			throw new DomainException('invalid_client_secret');
		}
		return $secret;
	}

	/**
	 * Whether a save must carry a secret: nothing usable is stored for this
	 * client id (first save, or the client id changes).
	 */
	public static function secretRequired(?string $storedClientId, bool $secretStored, string $clientId,
		#[\SensitiveParameter] ?string $secret): bool {
		return $secret === null && (!$secretStored || $storedClientId !== $clientId);
	}
}
