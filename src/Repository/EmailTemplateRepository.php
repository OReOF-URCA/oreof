<?php

namespace App\Repository;

use App\Entity\EmailTemplate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EmailTemplate>
 */
class EmailTemplateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EmailTemplate::class);
    }

    public function findOneForWorkflowAndTransition(string $workflow, string $transition, bool $onlyActive = true): ?EmailTemplate
    {
        $keys = [sprintf('%s_%s', $workflow, $transition)];
        if ($workflow === 'changeRf') {
            $keys[] = sprintf('rf_%s', $transition);
        }

        foreach ($keys as $key) {
            $criteria = ['workflow' => $key];
            if ($onlyActive) {
                $criteria['isActive'] = true;
            }
            $tpl = $this->findOneBy($criteria);
            if ($tpl instanceof EmailTemplate) {
                return $tpl;
            }
        }

        return null;
    }

    /**
     * @return array<string, EmailTemplate>
     */
    public function findAllIndexedByWorkflow(): array
    {
        $indexed = [];
        foreach ($this->findAll() as $tpl) {
            $wf = $tpl->getWorkflow();
            if (is_string($wf) && $wf !== '') {
                $indexed[$wf] = $tpl;
            }
        }

        return $indexed;
    }
}
