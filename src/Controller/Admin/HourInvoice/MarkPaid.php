<?php

namespace Base\Forge\Controller\Admin\HourInvoice;

use Base\Admin\Attribute\CrudAction;
use Base\Forge\Controller\Admin\Crud\HourInvoiceCrudController;
use Base\Forge\Entity\HourInvoice;
use Symfony\Component\HttpFoundation\Response;

#[CrudAction('/{entityId}/paid', crud: HourInvoiceCrudController::class)]
final class MarkPaid extends AbstractHourInvoiceAction
{
    public function __invoke(string $entityId): Response
    {
        /** @var HourInvoice $hours */
        $hours = $this->findEntity($entityId);

        return $this->attempt(function () use ($hours) {
            $this->hourInvoices->markPaid($hours);

            return $this->translator->trans('@forge.invoice.admin.marked_paid', ['{number}' => $hours->getInvoice()?->getNumber()]);
        });
    }
}
