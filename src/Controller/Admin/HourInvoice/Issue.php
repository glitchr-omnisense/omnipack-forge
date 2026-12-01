<?php

namespace Base\Forge\Controller\Admin\HourInvoice;

use Base\Admin\Attribute\CrudAction;
use Base\Forge\Controller\Admin\Crud\HourInvoiceCrudController;
use Base\Forge\Entity\HourInvoice;
use Symfony\Component\HttpFoundation\Response;

#[CrudAction('/{entityId}/issue', crud: HourInvoiceCrudController::class)]
final class Issue extends AbstractHourInvoiceAction
{
    public function __invoke(string $entityId): Response
    {
        /** @var HourInvoice $hours */
        $hours = $this->findEntity($entityId);

        return $this->attempt(fn () => $this->translator->trans('@forge.invoice.admin.issued', ['{number}' => $this->hourInvoices->issue($hours)->getNumber()]));
    }
}
