<?php

namespace App\Notifications;

use App\Models\ProviderSettlement;
use App\Models\User;

/** An admin recorded a payout to the provider, or a fee remittance from them. */
class SettlementNotification extends AppNotification
{
    public function __construct(public ProviderSettlement $settlement)
    {
    }

    protected function emailed(): bool
    {
        return true;
    }

    protected function payload(User $notifiable): array
    {
        $amount = PaymentNotification::peso($this->settlement->amount);
        $via = ['gcash' => 'GCash', 'maya' => 'Maya', 'bank' => 'bank transfer'][$this->settlement->method] ?? 'cash';
        $ref = $this->settlement->reference ? " (reference {$this->settlement->reference})" : '';
        $payout = $this->settlement->direction === ProviderSettlement::PAYOUT;

        return [
            'kind' => "settlement.{$this->settlement->direction}",
            'title' => $payout ? 'Payout sent' : 'Remittance recorded',
            'message' => $payout
                ? "LingkodHub sent you {$amount} by {$via}{$ref}."
                : "LingkodHub received your {$amount} fee remittance by {$via}{$ref}.",
            'link' => '/provider/earnings',
            'icon' => $payout ? 'bi-cash-stack' : 'bi-check2-circle',
            'tone' => 'success',
            'settlementId' => $this->settlement->id,
        ];
    }
}
