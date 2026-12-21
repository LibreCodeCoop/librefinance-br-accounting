<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting;

/**
 * Native OpenAPI response types of the Brazilian accounting module.
 *
 * @psalm-type LibreFinanceBrAccountingError = array{error: string}
 *
 * @psalm-type LibreFinanceBrAccountingProfile = array{
 *     companyId: int,
 *     cnpj: string,
 *     taxRegime: 'simples_nacional'|'lucro_presumido'|'lucro_real',
 *     cooperative: bool,
 *     cooperativeRegimeYear: ?int,
 *     environment: 'restricted'|'production',
 *     updatedBy: string,
 *     updatedAt: int,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingProfileList = array{
 *     profiles: list<LibreFinanceBrAccountingProfile>,
 *     productionAvailable: bool,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingCredential = array{
 *     kind: 'rfb_integra'|'cgibs',
 *     environment: 'restricted'|'production',
 *     clientId: string,
 *     secretSet: bool,
 *     updatedBy: string,
 *     updatedAt: int,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingCredentialList = array{
 *     credentials: list<LibreFinanceBrAccountingCredential>,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingDeleted = array{
 *     deleted: bool,
 * }
 */
final class ResponseDefinitions {
}
