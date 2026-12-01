<?php

namespace Base\Forge\Controller\Admin\HourInvoice;

use Base\Admin\Controller\AbstractCrudAction;
use Base\Forge\Service\HourInvoices;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the hours invoices' actions share: the service, the translator, and attempt() - the action run, what it
 * answers said in a flash (a refusal, a LogicException, said as one), then the list.
 */
abstract class AbstractHourInvoiceAction extends AbstractCrudAction
{
    public function __construct(protected readonly HourInvoices $hourInvoices, protected readonly TranslatorInterface $translator)
    {
    }

    /** @param callable(): string $do the action, answering what to tell */
    protected function attempt(callable $do): Response
    {
        try {
            $this->addFlash('success', $do());
        } catch (\LogicException $e) {
            $this->addFlash('danger', $this->translator->trans('@forge.invoice.admin.refused', ['{message}' => $e->getMessage()]));
        }

        return $this->redirectToIndex();
    }
}
