<?php

namespace App\Controller;

use App\Helper\JitsiAdminController;
use App\Service\ReminderService;
use App\Service\UserService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;

class CronController extends JitsiAdminController
{
    #[\Symfony\Component\Routing\Attribute\Route(path: '/cron/remember', name: 'cron_remember')]
    public function updateCronAkademie(Request $request, LoggerInterface $logger, UserService $userService, ReminderService $reminderService): JsonResponse
    {
        if ($request->query->get('token') !== $this->getParameter('cronToken')) {
            $message = ['error' => true, 'hinweis' => 'Token fehlerhaft', 'token' => $request->query->get('token'), 'ip' => $request->getClientIp()];
            $logger->error($message['hinweis'], $message);
            return new JsonResponse($message);
        }

        $filter = null;
        if ($request->query->get('host_url')) {
            $hostUrl = explode(',', $request->query->get('host_url'));
            foreach ($hostUrl as $data) {
                if ($data === 'null') {
                    $filter[] = null;
                } else {
                    $filter[] = $data;
                }
            }
        }

        return new JsonResponse($reminderService->sendReminder($filter));
    }

    #[\Symfony\Component\Routing\Attribute\Route(path: '/cron/run', name: 'cron_run')]
    public function updateCronRun(Request $request, LoggerInterface $logger, KernelInterface $kernel): Response
    {
        if ($request->query->get('token') !== $this->getParameter('cronToken')) {
            $message = ['error' => true, 'hinweis' => 'Token fehlerhaft', 'token' => $request->query->get('token'), 'ip' => $request->getClientIp()];
            $logger->error($message['hinweis'], $message);
            return new JsonResponse($message);
        }

        $application = new Application($kernel);
        $application->setAutoExit(false);

        $input = new ArrayInput(
            [
                'command'       => 'cron:run',
                '--script-name' => 'bin/console'
            ]
        );

        // You can use NullOutput() if you don't need the output
        $output = new BufferedOutput();
        $application->run($input, $output);
        $content = $output->fetch();

        return new Response($content);
    }
}
