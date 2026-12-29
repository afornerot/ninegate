<?php

namespace App\Command;

use App\Repository\ApiWidgetConfigRepository;
use App\Repository\ApiWidgetUserSecretRepository;
use App\Repository\VaultEntryRepository;
use App\Service\VaultCipher;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:secrets:rotate',
    description: 'Re-chiffre les secrets (coffre-fort et widgets API) avec la version de clé active',
)]
class RotateSecretsCommand extends Command
{
    public function __construct(
        private VaultCipher $cipher,
        private VaultEntryRepository $vaultEntryRepository,
        private ApiWidgetConfigRepository $apiWidgetConfigRepository,
        private ApiWidgetUserSecretRepository $apiWidgetUserSecretRepository,
        private EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $active = $this->cipher->getActiveVersion();
        $io->title(sprintf('Rotation des secrets vers %s', $active));

        $rotated = 0;
        $skipped = 0;

        foreach ($this->vaultEntryRepository->findAll() as $entry) {
            $cipher = $entry->getPasswordCipher();
            if (null === $cipher || '' === $cipher || !$this->cipher->needsRotation($cipher)) {
                ++$skipped;
                continue;
            }
            $entry->setPasswordCipher($this->cipher->encrypt($this->cipher->decrypt($cipher)));
            ++$rotated;
        }

        foreach ($this->apiWidgetConfigRepository->findAll() as $config) {
            $cipher = $config->getSecretEncrypted();
            if (null === $cipher || '' === $cipher || !$this->cipher->needsRotation($cipher)) {
                ++$skipped;
                continue;
            }
            $config->setSecretEncrypted($this->cipher->encrypt($this->cipher->decrypt($cipher)));
            $config->setSecretKeyVersion($active);
            ++$rotated;
        }

        foreach ($this->apiWidgetUserSecretRepository->findAll() as $entry) {
            $cipher = $entry->getSecretEncrypted();
            if ('' === $cipher || !$this->cipher->needsRotation($cipher)) {
                ++$skipped;
                continue;
            }
            $entry->setSecretEncrypted($this->cipher->encrypt($this->cipher->decrypt($cipher)));
            $entry->setSecretKeyVersion($active);
            $entry->touch();
            ++$rotated;
        }

        $this->em->flush();

        $io->success(sprintf('%d secret(s) re-chiffré(s), %d déjà à jour.', $rotated, $skipped));

        return Command::SUCCESS;
    }
}
