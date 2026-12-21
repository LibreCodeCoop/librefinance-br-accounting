<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain\Cbs;

use DomainException;

/**
 * Result file of a CBS DARF request (PCONT, the company's own CBS): the
 * DARF with its Pix code, bar code and PDF link, and the amounts due by the
 * payment deadline; or the reason the Receita did not generate it. Pure.
 */
final class DarfFile {
	public const MAX_BYTES = 1048576;

	/**
	 * @return array{generated: bool, code: string, message: ?string, pixCode: ?string, barcode: ?string,
	 *         pdfUrl: ?string, dueDate: ?string, principal: ?int, fine: ?int, interest: ?int, total: ?int}
	 * @throws DomainException invalid_darf_file
	 */
	public static function parse(string $json): array {
		if (strlen($json) > self::MAX_BYTES) {
			throw new DomainException('invalid_darf_file');
		}
		try {
			$file = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			throw new DomainException('invalid_darf_file');
		}
		if (!is_array($file) || !is_string($file['cdRetorno'] ?? null) || preg_match('/^[A-Z0-9_]{1,64}$/', $file['cdRetorno']) !== 1) {
			throw new DomainException('invalid_darf_file');
		}
		$code = $file['cdRetorno'];
		$message = is_string($file['mensagem'] ?? null) ? mb_substr($file['mensagem'], 0, 500) : null;
		$empty = ['generated' => false, 'code' => $code, 'message' => $message, 'pixCode' => null, 'barcode' => null,
			'pdfUrl' => null, 'dueDate' => null, 'principal' => null, 'fine' => null, 'interest' => null, 'total' => null];
		if ($code !== 'DARF_GERADO') {
			return $empty;
		}
		$darf = is_array($file['darf'] ?? null) ? $file['darf'] : [];
		$payment = is_array($file['informacoesPagamento'] ?? null) ? $file['informacoesPagamento'] : [];
		$barcode = is_string($darf['codigoBarras'] ?? null) ? preg_replace('/\D/', '', $darf['codigoBarras']) : '';
		$pix = is_string($darf['chavePIX'] ?? null) ? trim($darf['chavePIX']) : '';
		$pdf = is_string($darf['linkDarfPDF'] ?? null) ? $darf['linkDarfPDF'] : '';
		$due = is_string($payment['dataMaximaPagamento'] ?? null) ? $payment['dataMaximaPagamento'] : '';
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $due);
		if (preg_match('/^\d{44,48}$/', (string)$barcode) !== 1 || $date === false || $date->format('Y-m-d') !== $due
			|| ($pdf !== '' && !str_starts_with($pdf, 'https://')) || strlen($pix) > 512 || strlen($pdf) > 2000) {
			throw new DomainException('invalid_darf_file');
		}
		$total = CbsResultFile::cents($payment['valorDarfTotal'] ?? 0);
		if ($total <= 0) {
			throw new DomainException('invalid_darf_file');
		}
		return [
			'generated' => true,
			'code' => $code,
			'message' => $message,
			'pixCode' => $pix === '' ? null : $pix,
			'barcode' => (string)$barcode,
			'pdfUrl' => $pdf === '' ? null : $pdf,
			'dueDate' => $due,
			'principal' => CbsResultFile::cents($payment['valorDarfPrincipal'] ?? 0),
			'fine' => CbsResultFile::cents($payment['valorDarfMulta'] ?? 0),
			'interest' => CbsResultFile::cents($payment['valorDarfJuros'] ?? 0),
			'total' => $total,
		];
	}
}
