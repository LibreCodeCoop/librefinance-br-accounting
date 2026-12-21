<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain;

/**
 * Starting chart of accounts for a Brazilian service company or cooperative
 * after the tax reform: the usual groups of the Brazilian balance sheet and
 * income statement, the CBS and IBS accounts (credits to appropriate and
 * appropriated, amounts payable) and the withheld federal taxes. Codes carry
 * the "BR-" prefix so they never collide with an existing chart. The
 * referential codes of the Receita are mapped by the accountant (they depend
 * on the tax regime), not by this template.
 */
final class BrazilianChart {
	public const ID = 'br-reforma-tributaria';
	public const VERSION = 3;

	/** @return list<array{code: string, name: string, class: string, kind: string, parent: ?string}> */
	public static function accounts(): array {
		$rows = [];
		$add = static function (string $code, string $name, string $class, ?string $parent, bool $group = false) use (&$rows): void {
			$rows[] = ['code' => $code, 'name' => $name, 'class' => $class, 'kind' => $group ? 'group' : 'leaf', 'parent' => $parent];
		};
		$group = static fn (string $code, string $name, string $class, ?string $parent = null) => $add($code, $name, $class, $parent, true);

		$group('BR-1', 'Ativo', 'asset');
		$group('BR-1-1', 'Ativo circulante', 'asset', 'BR-1');
		$group('BR-1-1-1', 'Disponível', 'asset', 'BR-1-1');
		$add('BR-1-1-1-01', 'Caixa', 'asset', 'BR-1-1-1');
		$add('BR-1-1-1-02', 'Bancos conta movimento', 'asset', 'BR-1-1-1');
		$add('BR-1-1-1-03', 'Aplicações financeiras de liquidez imediata', 'asset', 'BR-1-1-1');
		$group('BR-1-1-2', 'Créditos', 'asset', 'BR-1-1');
		$add('BR-1-1-2-01', 'Clientes', 'asset', 'BR-1-1-2');
		$add('BR-1-1-2-02', 'Adiantamentos a cooperados', 'asset', 'BR-1-1-2');
		$add('BR-1-1-2-03', 'Adiantamentos a fornecedores', 'asset', 'BR-1-1-2');
		$group('BR-1-1-3', 'Tributos a recuperar', 'asset', 'BR-1-1');
		$add('BR-1-1-3-01', 'CBS - créditos a apropriar', 'asset', 'BR-1-1-3');
		$add('BR-1-1-3-02', 'CBS - créditos apropriados', 'asset', 'BR-1-1-3');
		$add('BR-1-1-3-03', 'IBS - créditos a apropriar', 'asset', 'BR-1-1-3');
		$add('BR-1-1-3-04', 'IBS - créditos apropriados', 'asset', 'BR-1-1-3');
		$add('BR-1-1-3-05', 'IRRF retido a compensar', 'asset', 'BR-1-1-3');
		$add('BR-1-1-3-06', 'CSLL retida a compensar', 'asset', 'BR-1-1-3');
		$add('BR-1-1-3-07', 'PIS retido a compensar', 'asset', 'BR-1-1-3');
		$add('BR-1-1-3-08', 'COFINS retida a compensar', 'asset', 'BR-1-1-3');
		$add('BR-1-1-3-09', 'CBS/IBS - ressarcimento solicitado', 'asset', 'BR-1-1-3');
		$group('BR-1-2', 'Ativo não circulante', 'asset', 'BR-1');
		$group('BR-1-2-1', 'Imobilizado', 'asset', 'BR-1-2');
		$add('BR-1-2-1-01', 'Computadores e periféricos', 'asset', 'BR-1-2-1');
		$add('BR-1-2-1-02', 'Móveis e utensílios', 'asset', 'BR-1-2-1');
		$add('BR-1-2-1-03', 'Máquinas e equipamentos', 'asset', 'BR-1-2-1');
		$add('BR-1-2-1-90', '(-) Depreciação acumulada', 'asset', 'BR-1-2-1');

		$group('BR-2', 'Passivo', 'liability');
		$group('BR-2-1', 'Passivo circulante', 'liability', 'BR-2');
		$add('BR-2-1-01', 'Fornecedores', 'liability', 'BR-2-1');
		$add('BR-2-1-02', 'Produção a pagar aos cooperados', 'liability', 'BR-2-1');
		$add('BR-2-1-03', 'Adiantamentos de clientes', 'liability', 'BR-2-1');
		$group('BR-2-1-4', 'Tributos a recolher', 'liability', 'BR-2-1');
		$add('BR-2-1-4-01', 'CBS a recolher', 'liability', 'BR-2-1-4');
		$add('BR-2-1-4-02', 'IBS a recolher', 'liability', 'BR-2-1-4');
		$add('BR-2-1-4-03', 'ISS a recolher', 'liability', 'BR-2-1-4');
		$add('BR-2-1-4-04', 'PIS a recolher', 'liability', 'BR-2-1-4');
		$add('BR-2-1-4-05', 'COFINS a recolher', 'liability', 'BR-2-1-4');
		$add('BR-2-1-4-06', 'IRPJ a recolher', 'liability', 'BR-2-1-4');
		$add('BR-2-1-4-07', 'CSLL a recolher', 'liability', 'BR-2-1-4');
		$add('BR-2-1-4-08', 'IRRF a recolher', 'liability', 'BR-2-1-4');
		$add('BR-2-1-4-09', 'INSS a recolher', 'liability', 'BR-2-1-4');
		$add('BR-2-1-4-10', 'CBS/IBS retidos como adquirente a recolher', 'liability', 'BR-2-1-4');
		$group('BR-2-2', 'Passivo não circulante', 'liability', 'BR-2');
		$add('BR-2-2-01', 'Empréstimos e financiamentos', 'liability', 'BR-2-2');

		$group('BR-3', 'Patrimônio líquido', 'equity');
		$add('BR-3-01', 'Capital social subscrito', 'equity', 'BR-3');
		$add('BR-3-02', '(-) Capital a integralizar', 'equity', 'BR-3');
		$add('BR-3-03', 'Fundo de reserva', 'equity', 'BR-3');
		$add('BR-3-04', 'Fundo de assistência técnica, educacional e social (FATES)', 'equity', 'BR-3');
		$add('BR-3-05', 'Sobras ou perdas à disposição da assembleia', 'equity', 'BR-3');
		$add('BR-3-06', 'Lucros ou prejuízos acumulados', 'equity', 'BR-3');

		$group('BR-4', 'Receitas', 'revenue');
		$add('BR-4-01', 'Receita de serviços - atos cooperativos', 'revenue', 'BR-4');
		$add('BR-4-02', 'Receita de serviços - atos não cooperativos', 'revenue', 'BR-4');
		$add('BR-4-03', 'Receitas financeiras', 'revenue', 'BR-4');
		$add('BR-4-04', 'Outras receitas', 'revenue', 'BR-4');

		$group('BR-5', 'Custos, despesas e dispêndios', 'expense');
		$group('BR-5-1', 'Deduções da receita', 'expense', 'BR-5');
		$add('BR-5-1-01', 'ISS sobre serviços', 'expense', 'BR-5-1');
		$add('BR-5-1-02', 'PIS sobre receita', 'expense', 'BR-5-1');
		$add('BR-5-1-03', 'COFINS sobre receita', 'expense', 'BR-5-1');
		$add('BR-5-1-04', 'Cancelamentos e descontos', 'expense', 'BR-5-1');
		$add('BR-5-1-05', 'CBS e IBS sobre serviços', 'expense', 'BR-5-1');
		$group('BR-5-2', 'Custo dos serviços', 'expense', 'BR-5');
		$add('BR-5-2-01', 'Produção dos cooperados', 'expense', 'BR-5-2');
		$add('BR-5-2-02', 'Serviços de terceiros', 'expense', 'BR-5-2');
		$group('BR-5-3', 'Despesas administrativas', 'expense', 'BR-5');
		$add('BR-5-3-01', 'Aluguel e condomínio', 'expense', 'BR-5-3');
		$add('BR-5-3-02', 'Energia, água e telefonia', 'expense', 'BR-5-3');
		$add('BR-5-3-03', 'Softwares e serviços em nuvem', 'expense', 'BR-5-3');
		$add('BR-5-3-04', 'Honorários contábeis e jurídicos', 'expense', 'BR-5-3');
		$add('BR-5-3-05', 'Planos de saúde', 'expense', 'BR-5-3');
		$add('BR-5-3-06', 'Depreciação', 'expense', 'BR-5-3');
		$add('BR-5-3-07', 'Outras despesas administrativas', 'expense', 'BR-5-3');
		$group('BR-5-4', 'Despesas tributárias', 'expense', 'BR-5');
		$add('BR-5-4-01', 'CBS/IBS não recuperáveis', 'expense', 'BR-5-4');
		$add('BR-5-4-02', 'Taxas e contribuições', 'expense', 'BR-5-4');
		$add('BR-5-4-03', '(-) Recuperação de CBS/IBS sobre compras', 'expense', 'BR-5-4');
		$group('BR-5-5', 'Despesas financeiras', 'expense', 'BR-5');
		$add('BR-5-5-01', 'Tarifas bancárias', 'expense', 'BR-5-5');
		$add('BR-5-5-02', 'Juros e multas', 'expense', 'BR-5-5');
		$group('BR-5-6', 'Tributos sobre o resultado', 'expense', 'BR-5');
		$add('BR-5-6-01', 'IRPJ', 'expense', 'BR-5-6');
		$add('BR-5-6-02', 'CSLL', 'expense', 'BR-5-6');
		return $rows;
	}

	/**
	 * Accounts the CBS/IBS postings use by default, by role. The workspace
	 * may point each role to another account.
	 *
	 * @return array<string, string>
	 */
	public static function taxRoles(): array {
		return [
			'cbs_payable' => 'BR-2-1-4-01',
			'ibs_payable' => 'BR-2-1-4-02',
			'cbs_credit_to_appropriate' => 'BR-1-1-3-01',
			'cbs_credit_appropriated' => 'BR-1-1-3-02',
			'ibs_credit_to_appropriate' => 'BR-1-1-3-03',
			'ibs_credit_appropriated' => 'BR-1-1-3-04',
			'acquirer_payable' => 'BR-2-1-4-10',
			'refund_requested' => 'BR-1-1-3-09',
			'non_recoverable' => 'BR-5-4-01',
			'purchase_credit_recovery' => 'BR-5-4-03',
			'sales_tax' => 'BR-5-1-05',
		];
	}
}
