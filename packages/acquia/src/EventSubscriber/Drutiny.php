<?php

namespace Drutiny\Acquia\EventSubscriber;

use Drutiny\Attribute\Plugin;
use Drutiny\Attribute\PluginField;
use Drutiny\Plugin as DrutinyPlugin;
use Drutiny\Plugin\FieldType;
use Drutiny\Plugin\Question;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\EventDispatcher\GenericEvent;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Drutiny\Plugin\PluginRequiredException;
use Zumba\Amplitude\Amplitude;
use loophp\phposinfo\OsInfo;

/**
 * The 'acquia:telemetry' plugin schema is declared here (on the consumer).
 */
#[Plugin(name: 'acquia:telemetry')]
#[PluginField(
    name: 'consent',
    description: "Enable anonymous sharing of usage and performance data with Acquia",
    type: FieldType::CONFIG,
    ask: Question::CONFIRMATION
)]
class Drutiny implements EventSubscriberInterface
{
    protected DrutinyPlugin $plugin;
    protected Amplitude $telemetry;
    protected $consent = false;

    public function __construct(DrutinyPlugin $plugin, Amplitude $telemetry)
    {
        $this->plugin = $plugin;
        $this->telemetry = $telemetry;
    }

    public static function getSubscribedEvents()
    {
        return [
          'application.run' => 'initializeTelemetry',
          'application.done' => 'sendTelemetry',
          'console.command' => 'trackCommand',
          'assessment' => 'trackAssessment',
          'audit' => 'trackAudit'
        ];
    }

    /**
     * Initiatize amplitude analytics.
     */
    public function initializeTelemetry(GenericEvent $event)
    {
        // Telemetry is opt-in: only active once the user has configured the
        // acquia:telemetry plugin and granted consent.
        if (!$this->plugin->isInstalled()) {
            return;
        }
        try {
            $this->consent = (bool) $this->plugin->consent;
        } catch (PluginRequiredException $e) {
            $this->consent = false;
        }
    }

    /**
     * Initiatize amplitude analytics.
     */
    public function sendTelemetry(GenericEvent $event)
    {
        $this->telemetry->setDeviceId(OsInfo::uuid())->logQueuedEvents();
    }

    /**
     * Track the command data.
     */
    public function trackCommand(ConsoleCommandEvent $event)
    {
        if (!$this->consent) {
            return;
        }
        $command = $event->getCommand();
        $input = $event->getInput();

        $args = $input->getArguments();
        if ($input->hasOption('uri')) {
            $args['uri'] = $input->getOption('uri');
        }

        $this->telemetry
          ->queueEvent('console.command', $args)
          ->setDeviceId(OsInfo::uuid())->logQueuedEvents();
    }

    /**
     * Track Assessment.
     */
    public function trackAssessment(GenericEvent $event)
    {
        if (!$this->consent) {
            return;
        }
        $args = $event->getArguments();
        $this->telemetry
          ->queueEvent('assessment', $args)
          ->setDeviceId(OsInfo::uuid())->logQueuedEvents();
    }

    /**
     * Track Assessment.
     */
    public function trackAudit(GenericEvent $event)
    {
        if (!$this->consent) {
            return;
        }
        $args = $event->getArguments();
        // Do not track who pass/failed what.
        unset($args['uri']);
        $this->telemetry
          ->queueEvent('audit', $args);
    }
}
