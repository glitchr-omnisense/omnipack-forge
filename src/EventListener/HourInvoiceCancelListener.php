<?php

namespace Base\Forge\EventListener;

use Base\Contract\Lifecycle\Listeners;
use Base\Contract\Lifecycle\OnFlush;
use Base\Contract\Schedule;
use Base\Database\Repository\Repositories;
use Base\Forge\Entity\HourInvoice;
use Base\Marketplace\Entity\Invoice;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * An invoice of hours cancelled by a credit note - from the forge's screen
 * (Service\HourInvoices::credit()) or from marketplace's own (its "credit
 * note", its "reissue") - releases its hours in the same flush: each time
 * entry forgets the line that billed it and can be invoiced again. The rule
 * lives here once, so no screen can cancel an invoice and leave its hours
 * billed. A neutral lifecycle listener (OnFlush): the persistence that
 * writes the invoice calls it.
 */
#[AutoconfigureTag(Listeners::TAG)]
final class HourInvoiceCancelListener
{
    public function __construct(private readonly Repositories $repositories)
    {
    }

    public function __invoke(object $event): void
    {
        if (!$event instanceof OnFlush || !$event->unitOfWork instanceof Schedule) {
            return;
        }
        $unitOfWork = $event->unitOfWork;
        foreach ($unitOfWork->scheduledUpdates() as $invoice) {
            if (!$invoice instanceof Invoice || !\array_key_exists('creditNote', $unitOfWork->changes($invoice)) || null === $invoice->getCreditNote()) {
                continue;
            }
            $hourInvoice = $this->repositories->of(HourInvoice::class)->findOneBy(['invoice' => $invoice]);
            if (null === $hourInvoice || $hourInvoice->getCreditNote()) {
                continue;
            }
            $released = $hourInvoice->cancelledBy($invoice->getCreditNote());
            $unitOfWork->recompute($hourInvoice);
            foreach ($released as $entry) {
                $unitOfWork->recompute($entry);
            }
        }
    }
}
