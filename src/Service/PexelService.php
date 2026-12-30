<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class PexelService
{
    public function __construct(private readonly HttpClientInterface $client, private readonly ParameterBagInterface $parameterBag, private readonly LoggerInterface $logger)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getImageFromPexels(): ?array
    {
        $image      = null;
        $noExternal = $this->parameterBag->get('enterprise_noExternal');
        if ($this->parameterBag->get('laF_pexel_api_key') !== '' && $noExternal == 0) {
            try {
                $cache = new FilesystemAdapter();
                $value = $cache->get(
                    'pexels_image',
                    function (ItemInterface $item) {
                        /** @var int|string $refreshTime */
                        $refreshTime = $this->parameterBag->get('laF_pexel_refresh_time');
                        $item->expiresAfter(intval($refreshTime));

                        $s    = [];
                        $hour = new \DateTimeImmutable()->format('H');
                        if ($hour < 7) {
                            $s = ['night', 'northern lights'];
                        } elseif ($hour < 9) {
                            $s = ['sunrise', 'germany', 'bavaria'];
                        } elseif ($hour < 11) {
                            $s = ['city', 'valley', 'animal', 'dessert', 'cat', 'forest', 'mountain'];
                        } elseif ($hour < 18) {
                            $s = ['lake', 'ocean', 'underwater', 'reef'];
                        } elseif ($hour < 21) {
                            $s = ['sunset', 'clouds'];
                        } else {
                            $s = ['night', 'northern lights'];
                        }

                        $response = $this->client->request(
                            'GET',
                            'https://api.pexels.com/v1/search?query=' . $s[random_int(0, sizeof($s) - 1)] . '&per_page=80',
                            [
                                'timeout' => 3,
                                'headers' => [
                                    'Authorization' => $this->parameterBag->get('laF_pexel_api_key'),
                                ]
                            ]
                        );
                        return $response->getContent();
                    }
                );
                $imageArr = json_decode($value, true)['photos'] ?? [];
                if (sizeof($imageArr) > 0) {
                    $image = $imageArr[array_rand($imageArr)];
                }
            } catch (\Throwable $exception) {
                $this->logger->warning('Could not fetch the pexels image', ['exception' => $exception]);
            }
        }

        return $image;
    }
}
