<?php

namespace Base\Forge\EventSubscriber;

use Base\Contract\Lifecycle\Listeners;
use Base\Contract\Lifecycle\OnFlush;
use Base\Contract\Schedule;
use Base\Database\Repository\Repositories;
use Base\Forge\Entity\HourCredit;
use Base\Forge\Entity\TimeEntry;
use Base\Forge\Service\HourLedger;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Keeps every time entry's debit line in step with it, whoever writes the
 * entry (the back office, a command, a fixture): logged, changed or made
 * non-billable, the client's balance follows in the same flush. A deleted
 * entry takes its line with it (ON DELETE CASCADE). A neutral lifecycle
 * listener (OnFlush): the persistence that writes the entry calls it.
 */
#[AutoconfigureTag(Listeners::TAG)]
final class TimeEntryLedgerSubscriber
{
    public function __construct(private readonly HourLedger $ledger, private readonly Repositories $repositories)
    {
    }

    public function __invoke(object $event): void
    {
        if (!$event instanceof OnFlush || !$event->unitOfWork instanceof Schedule) {
            return;
        }
        $unitOfWork = $event->unitOfWork;

        $entries = array_filter(
            [...$unitOfWork->scheduledInsertions(), ...$unitOfWork->scheduledUpdates()],
            fn (object $entity) => $entity instanceof TimeEntry,
        );

        foreach ($entries as $entry) {
            $existing = $entry->getId() ? $this->repositories->of(HourCredit::class)->findOneBy(['timeEntry' => $entry]) : null;
            // Moved to another client's project: its debit moves with it - it
            // stayed on the old client, and the new one was never charged.
            $client = $entry->getProject()?->getClient();
            if ($existing && $client && $existing->getUser() !== $client) {
                $existing->setUser($client);
            }
            $credit = $this->ledger->debitFor($entry, $existing);

            if ($credit) {
                if (!$existing) {
                    $unitOfWork->persist($credit);
                }
                // A new line's first change set, an existing one's computed again.
                $unitOfWork->recompute($credit);
            } elseif ($existing) {
                $unitOfWork->remove($existing);
            }
        }
    }
}
