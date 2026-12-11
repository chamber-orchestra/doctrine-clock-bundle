<?php

declare(strict_types=1);

/*
 * This file is part of the ChamberOrchestra package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ChamberOrchestra\DoctrineClockBundle\Entity;

use ChamberOrchestra\DoctrineClockBundle\Mapping\Attribute\UpdateTimestamp;
use ChamberOrchestra\DoctrineClockBundle\Type\PrecisedDatePointType;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Clock\DatePoint;

#[ORM\MappedSuperclass]
trait PrecisedTimestampUpdateTrait
{
    #[UpdateTimestamp]
    #[ORM\Column(type: PrecisedDatePointType::NAME, scale: 6, nullable: false)]
    protected DatePoint $updatedDatetime;

    public function getUpdatedDatetime(): DatePoint
    {
        return $this->updatedDatetime;
    }

    public function setUpdatedDatetime(DatePoint $updatedDatetime): void
    {
        $this->updatedDatetime = $updatedDatetime;
    }
}
