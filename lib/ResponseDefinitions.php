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
 *     taxRegime: 'mei'|'simples_nacional'|'lucro_presumido'|'lucro_real',
 *     cooperative: bool,
 *     cooperativeRegimeYear: ?int,
 *     environment: 'restricted'|'production',
 *     meiOpenedOn: ?string,
 *     meiCargo: bool,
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
 * @psalm-type LibreFinanceBrAccountingObligation = array{
 *     id: string,
 *     name: string,
 *     period: string,
 *     dueDate: string,
 *     source: string,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingObligationCalendar = array{
 *     companyId: int,
 *     from: string,
 *     to: string,
 *     obligations: list<LibreFinanceBrAccountingObligation>,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingMeiMonth = array{
 *     period: string,
 *     products: int,
 *     services: int,
 *     recorded: bool,
 *     issuedServices: ?int,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingMeiYear = array{
 *     companyId: int,
 *     year: int,
 *     openedOn: string,
 *     cargo: bool,
 *     months: list<LibreFinanceBrAccountingMeiMonth>,
 *     products: int,
 *     services: int,
 *     total: int,
 *     limit: int,
 *     annualLimit: int,
 *     limitMonths: int,
 *     limitSource: string,
 *     level: 'ok'|'near'|'exceeded'|'exceeded_over_20',
 * }
 *
 * @psalm-type LibreFinanceBrAccountingCnpjService = array{
 *     enabled: bool,
 *     service: ?string,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingCnpjLookup = array{
 *     cnpj: string,
 *     legalName: string,
 *     tradeName: ?string,
 *     status: ?string,
 *     statusDate: ?string,
 *     activityCode: ?string,
 *     activity: ?string,
 *     address: array{line1: ?string, line2: ?string, city: ?string, region: ?string, postalCode: ?string},
 *     service: string,
 *     lookedUpAt: int,
 *     dataDate: ?string,
 *     contacts: list<array{id: int, name: string}>,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingImportError = array{
 *     error: string,
 *     errors: list<array{row: int, error: string}>,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingAssociate = array{
 *     id: int,
 *     taxId: string,
 *     name: string,
 *     admittedOn: ?string,
 *     leftOn: ?string,
 *     updatedBy: string,
 *     updatedAt: int,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingAssociateList = array{
 *     associates: list<LibreFinanceBrAccountingAssociate>,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingAssociateState = array{
 *     tax_id: string,
 *     name: string,
 *     admitted_on: ?string,
 *     left_on: ?string,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingAssociateLog = array{
 *     entries: list<array{
 *         associateId: int,
 *         action: 'created'|'updated'|'deleted',
 *         before: ?LibreFinanceBrAccountingAssociateState,
 *         after: ?LibreFinanceBrAccountingAssociateState,
 *         actor: string,
 *         at: int,
 *     }>,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingAssociatesFile = array{
 *     date: string,
 *     fileName: ?string,
 *     content: ?string,
 *     count: int,
 *     problems: list<array{id: int, problem: string}>,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingImported = array{
 *     created: int,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingDeleted = array{
 *     deleted: bool,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingCbsRequest = array{
 *     id: int,
 *     kind: 'debitos'|'creditos'|'pagamentos'|'recolhimentos',
 *     environment: 'restricted'|'production',
 *     status: 'pending'|'processing'|'completed'|'error'|'expired'|'failed',
 *     errorCode: ?string,
 *     items: ?int,
 *     requestedBy: string,
 *     requestedAt: int,
 *     checkedAt: ?int,
 *     completedAt: ?int,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingCbsRequestList = array{
 *     requests: list<LibreFinanceBrAccountingCbsRequest>,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingCbsPeriod = array{
 *     period: string,
 *     debitAssessed: int,
 *     debitBalance: int,
 *     creditAssessed: int,
 *     creditBalance: int,
 *     paidPrincipal: int,
 *     paidTotal: int,
 *     acquirerPrincipal: int,
 *     acquirerTotal: int,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingCbsSummary = array{
 *     companyId: int,
 *     environment: 'restricted'|'production',
 *     periods: list<LibreFinanceBrAccountingCbsPeriod>,
 *     lastCompleted: ?int,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingCbsItem = array{
 *     amount: int,
 *     balance: int,
 *     origin: ?int,
 *     document: ?int,
 *     documentKey: ?string,
 *     date: ?string,
 *     data: array<string, mixed>,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingCbsItemList = array{
 *     kind: string,
 *     period: string,
 *     items: list<LibreFinanceBrAccountingCbsItem>,
 *     truncated: bool,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingPostingAccount = array{
 *     role: string,
 *     accountId: ?int,
 *     configured: bool,
 *     suggestedCode: string,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingPostingAccounts = array{
 *     companyId: int,
 *     accounts: list<LibreFinanceBrAccountingPostingAccount>,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingPosting = array{
 *     id: int,
 *     kind: 'cbs_month'|'nfse',
 *     period: string,
 *     documentKey: ?string,
 *     amount: int,
 *     journals: int,
 *     status: 'posted'|'voided',
 *     postedBy: string,
 *     postedAt: int,
 *     voidedAt: ?int,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingPostingList = array{
 *     postings: list<LibreFinanceBrAccountingPosting>,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingDocumentSync = array{
 *     period: string,
 *     documents: int,
 *     posted: int,
 *     reversed: int,
 *     unchanged: int,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingDarf = array{
 *     id: int,
 *     environment: 'restricted'|'production',
 *     period: string,
 *     partialAmount: ?int,
 *     status: 'pending'|'processing'|'completed'|'error'|'expired'|'failed',
 *     errorCode: ?string,
 *     generated: bool,
 *     message: ?string,
 *     pixCode: ?string,
 *     barcode: ?string,
 *     pdfUrl: ?string,
 *     dueDate: ?string,
 *     principal: ?int,
 *     fine: ?int,
 *     interest: ?int,
 *     total: ?int,
 *     requestedBy: string,
 *     requestedAt: int,
 *     completedAt: ?int,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingDarfList = array{
 *     darfs: list<LibreFinanceBrAccountingDarf>,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingJournalLine = array{
 *     accountId: int,
 *     debitMinor?: int,
 *     creditMinor?: int,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingJournal = array{
 *     date: string,
 *     description: string,
 *     reference: string,
 *     lines: list<LibreFinanceBrAccountingJournalLine>,
 * }
 *
 * @psalm-type LibreFinanceBrAccountingCbsPostingPreview = array{
 *     period: string,
 *     blocker: ?string,
 *     appropriated: int,
 *     used: int,
 *     journals: list<LibreFinanceBrAccountingJournal>,
 *     posted: ?LibreFinanceBrAccountingPosting,
 *     upToDate: bool,
 * }
 */
final class ResponseDefinitions {
}
