<?php

namespace App\Entity;

use App\Repository\RoomsRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Ignore;

#[ORM\Entity(repositoryClass: RoomsRepository::class)]
#[ORM\Index(fields: ['endDateUtc'], name: 'idx_rooms_end_date_utc')]
#[ORM\Index(fields: ['startUtc'], name: 'idx_rooms_start_utc')]
#[ORM\Index(fields: ['scheduleMeeting'], name: 'idx_rooms_schedule_meeting')]
#[ORM\Index(fields: ['persistantRoom'], name: 'idx_rooms_persistant_room')]
#[ORM\Index(fields: ['endDateUtc', 'startUtc', 'scheduleMeeting', 'persistantRoom'], name: 'idx_rooms_time_filter_composite')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(fields: ['uid'], name: 'idx_rooms_uid')]
#[ORM\Index(fields: ['uidReal'], name: 'idx_rooms_uid_real')]
#[ORM\Index(fields: ['uidParticipant'], name: 'idx_rooms_uid_participant')]
#[ORM\Index(fields: ['uidModerator'], name: 'idx_rooms_uid_moderator')]
class Rooms
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private ?string $name = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $start = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $enddate = null;

    /**
     * @var Collection<int, User>
     */
    #[ORM\ManyToMany(targetEntity: User::class, inversedBy: 'rooms')]
    #[Ignore]
    private Collection $user;

    #[ORM\ManyToOne(targetEntity: Server::class, fetch: 'EAGER', inversedBy: 'rooms')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Server $server = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private ?string $uid = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'roomModerator')]
    #[ORM\JoinColumn(nullable: true)]
    #[Ignore]
    private ?User $moderator = null;

    #[ORM\Column(type: 'float')]
    private ?float $duration = null;

    #[ORM\Column(type: 'integer')]
    private ?int $sequence = null;

    #[ORM\Column(type: Types::STRING, length: 36, nullable: true)]
    private ?string $uidReal = null;

    #[ORM\Column(type: 'boolean')]
    private bool $onlyRegisteredUsers = false;

    #[ORM\Column(type: Types::TEXT, length: 65535, nullable: true)]
    private ?string $agenda = null;

    /**
     * @var Collection<int, RoomsUser>
     */
    #[ORM\OneToMany(targetEntity: RoomsUser::class, mappedBy: 'room', cascade: ['persist'], orphanRemoval: true)]
    #[Ignore]
    private Collection $userAttributes;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $dissallowScreenshareGlobal = null;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $dissallowPrivateMessage = null;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $public = true;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $showRoomOnJoinpage = null;

    #[ORM\Column(type: Types::STRING, length: 36, nullable: true)]
    private ?string $uidParticipant = null;

    #[ORM\Column(type: Types::STRING, length: 36, nullable: true)]
    private ?string $uidModerator = null;

    /**
     * @var Collection<int, Subscriber>
     */
    #[ORM\OneToMany(targetEntity: Subscriber::class, mappedBy: 'room', cascade: ['persist', 'remove'])]
    #[Ignore]
    private Collection $subscribers;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $maxParticipants = null;

    /**
     * @var Collection<int, Scheduling>
     */
    #[ORM\OneToMany(targetEntity: Scheduling::class, mappedBy: 'room')]
    #[Ignore]
    private Collection $schedulings;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $scheduleMeeting = null;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $waitinglist = null;

    /**
     * @var Collection<int, Waitinglist>
     */
    #[ORM\OneToMany(targetEntity: Waitinglist::class, mappedBy: 'room', cascade: ['persist', 'remove'])]
    #[Ignore]
    private Collection $waitinglists;

    #[ORM\ManyToOne(targetEntity: Repeat::class, inversedBy: 'rooms')]
    private ?Repeat $repeater = null;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $repeaterRemoved = null;

    #[ORM\OneToOne(targetEntity: Repeat::class, mappedBy: 'prototyp', cascade: ['persist', 'remove'])]
    #[Ignore]
    private ?Repeat $repeaterProtoype = null;

    /**
     * @var Collection<int, User>
     */
    #[ORM\ManyToMany(targetEntity: User::class, inversedBy: 'protoypeRooms')]
    #[ORM\JoinTable(name: 'prototype_users')]
    private Collection $prototypeUsers;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $persistantRoom = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $slug = null;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $totalOpenRooms = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $totalOpenRoomsOpenTime = 30;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $timeZone = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $startUtc = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $endDateUtc = null;

    /**
     * @var Collection<int, User>
     */
    #[ORM\ManyToMany(targetEntity: User::class, mappedBy: 'favorites')]
    private Collection $favoriteUsers;

    /**
     * The deputies of the moderator that he opened this conference for. Without an entry here the
     * default applies: only a room another deputy created is manageable by deputies.
     *
     * @var Collection<int, Deputy>
     */
    #[ORM\ManyToMany(targetEntity: Deputy::class)]
    #[ORM\JoinTable(name: 'room_allowed_deputies')]
    #[Ignore]
    private Collection $allowedDeputies;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $lobby = null;

    /**
     * @var Collection<int, LobbyWaitungUser>
     */
    #[ORM\OneToMany(targetEntity: LobbyWaitungUser::class, mappedBy: 'room', orphanRemoval: true)]
    #[Ignore]
    private Collection $lobbyWaitungUsers;

    /**
     * @var Collection<int, RoomStatus>
     */
    #[ORM\OneToMany(targetEntity: RoomStatus::class, mappedBy: 'room', orphanRemoval: true)]
    #[Ignore]
    private Collection $roomstatuses;

    #[ORM\OneToOne(targetEntity: CallerRoom::class, mappedBy: 'room', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Ignore]
    private ?CallerRoom $callerRoom = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $startTimestamp = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $endTimestamp = null;

    /**
     * @var Collection<int, CallerId>
     */
    #[ORM\OneToMany(targetEntity: CallerId::class, mappedBy: 'room', orphanRemoval: true, cascade: ['persist', 'remove'])]
    #[Ignore]
    private Collection $callerIds;

    #[ORM\ManyToOne(targetEntity: Tag::class, inversedBy: 'rooms')]
    #[Ignore]
    private ?Tag $tag = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $hostUrl = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $secondaryName = null;

    /** @var Collection<int, CalloutSession> */
    #[ORM\OneToMany(mappedBy: 'room', targetEntity: CalloutSession::class, orphanRemoval: true)]
    #[Ignore]
    private Collection $calloutSessions;

    #[ORM\ManyToOne(inversedBy: 'creatorOf')]
    #[ORM\JoinColumn(nullable: true)]
    #[Ignore]
    private ?User $creator = null;

    /** @var Collection<int, Log> */
    #[ORM\OneToMany(mappedBy: 'room', targetEntity: Log::class)]
    private Collection $logs;

    #[ORM\Column(type: Types::BOOLEAN, nullable: false)]
    private bool $allowMaybeOption = true;

    #[ORM\Column(nullable: true)]
    private ?int $maxUser = null;

    #[ORM\Column(nullable: true)]
    private ?bool $disableSelfSubscriptionDoubleOptIn = null;

    /**
     * @var Collection<int, UploadedRecording>
     */
    #[ORM\OneToMany(mappedBy: 'room', targetEntity: UploadedRecording::class, orphanRemoval: true)]
    private Collection $uploadedRecordings;

    /**
     * @var Collection<int, Recording>
     */
    #[ORM\OneToMany(mappedBy: 'room', targetEntity: Recording::class, orphanRemoval: true)]
    private Collection $liveKitRecordings;

    #[ORM\Column(length: 1000, nullable: true)]
    private ?string $calendly_uri = null;

    #[ORM\ManyToOne]
    private ?Server $originalServer = null;

    /**
     * @var Collection<int, Transcription>
     */
    #[ORM\OneToMany(mappedBy: 'room', targetEntity: Transcription::class, orphanRemoval: true)]
    private Collection $transcriptions;

    #[ORM\Column(name: 'is_e2ee_enabled', options: ['default' => false])]
    private bool $isE2EEEnabled = false;

    #[ORM\Column(nullable: true)]
    private ?bool $isFastConference = false;

    #[ORM\Column(nullable: false, options: ['default' => false])]
    private bool $enableTranscription = false;

    #[ORM\Column(nullable: false)]
    private ?\DateTimeImmutable $createdAt = null;

    /**
     * @var Collection<int, ProvisionerRecord>
     */
    #[ORM\OneToMany(mappedBy: 'room', targetEntity: ProvisionerRecord::class, orphanRemoval: true)]
    private Collection $provisionerRecords;

    public function __construct()
    {
        $this->user               = new ArrayCollection();
        $this->userAttributes     = new ArrayCollection();
        $this->subscribers        = new ArrayCollection();
        $this->schedulings        = new ArrayCollection();
        $this->waitinglists       = new ArrayCollection();
        $this->prototypeUsers     = new ArrayCollection();
        $this->favoriteUsers      = new ArrayCollection();
        $this->allowedDeputies    = new ArrayCollection();
        $this->lobbyWaitungUsers  = new ArrayCollection();
        $this->roomstatuses       = new ArrayCollection();
        $this->callerIds          = new ArrayCollection();
        $this->calloutSessions    = new ArrayCollection();
        $this->logs               = new ArrayCollection();
        $this->uploadedRecordings = new ArrayCollection();
        $this->liveKitRecordings   = new ArrayCollection();
        $this->transcriptions      = new ArrayCollection();
        $this->provisionerRecords  = new ArrayCollection();
    }

    public function __clone()
    {
        // A cloned room is a new occurrence: it must not share the identifier or
        // any collection with the room it was copied from.
        $this->id = null;

        $this->user               = new ArrayCollection();
        $this->userAttributes     = new ArrayCollection();
        $this->subscribers        = new ArrayCollection();
        $this->schedulings        = new ArrayCollection();
        $this->waitinglists       = new ArrayCollection();
        $this->prototypeUsers     = new ArrayCollection();
        $this->favoriteUsers      = new ArrayCollection();
        $this->allowedDeputies    = new ArrayCollection($this->allowedDeputies->toArray());
        $this->lobbyWaitungUsers  = new ArrayCollection();
        $this->roomstatuses       = new ArrayCollection();
        $this->callerIds          = new ArrayCollection();
        $this->calloutSessions    = new ArrayCollection();
        $this->logs               = new ArrayCollection();
        $this->uploadedRecordings = new ArrayCollection();
        $this->liveKitRecordings  = new ArrayCollection();
        $this->transcriptions     = new ArrayCollection();

        $this->callerRoom       = null;
        $this->repeaterProtoype = null;
    }

    /**
     * Returns a fully populated copy of this room: a clean clone (fresh identity
     * and collections) that gets the participants and their room attributes
     * copied into it again. Dial-in data, schedules, subscribers and live-session
     * state are not copied: the copy is a new meeting and must get its own.
     */
    public function duplicate(): self
    {
        $copy = clone $this;

        foreach ($this->getUser() as $user) {
            $copy->addUser($user);
        }
        foreach ($this->getUserAttributes() as $attribute) {
            $copy->addUserAttribute($attribute->copyForRoom($copy));
        }

        return $copy;
    }

    public function normalize(string $propertyName): string
    {
        return 'org_' . $propertyName;
    }


    public function setUTCTime(): void
    {
        $srcTz = $this->timeZone ? new \DateTimeZone($this->timeZone) : null;

        if ($this->start) {
            /** @var \DateTimeImmutable $dt */
            $dt                   = \DateTimeImmutable::createFromFormat(
                'Y-m-d H:i:s',
                $this->start->format('Y-m-d H:i:s'),
                $srcTz ?? $this->start->getTimezone()
            );
            $utc                  = $dt->setTimezone(new \DateTimeZone('UTC'));
            $this->startUtc       = $utc;
            $this->startTimestamp = $utc->getTimestamp();
        } else {
            $this->startUtc       = null;
            $this->startTimestamp = null;
        }

        if ($this->enddate) {
            /** @var \DateTimeImmutable $dt */
            $dt                 = \DateTimeImmutable::createFromFormat(
                'Y-m-d H:i:s',
                $this->enddate->format('Y-m-d H:i:s'),
                $srcTz ?? $this->enddate->getTimezone()
            );
            $utc                = $dt->setTimezone(new \DateTimeZone('UTC'));
            $this->endDateUtc   = $utc;
            $this->endTimestamp = $utc->getTimestamp();
        } else {
            $this->endDateUtc   = null;
            $this->endTimestamp = null;
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getStart(): ?\DateTimeImmutable
    {
        return $this->start;
    }

    public function setStart(?\DateTimeImmutable $start): self
    {
        $this->start = $start;
        $this->setUTCTime();
        return $this;
    }

    public function getEnddate(): ?\DateTimeImmutable
    {
        return $this->enddate;
    }

    public function setEnddate(?\DateTimeImmutable $enddate): self
    {
        $this->enddate = $enddate;
        $this->setUTCTime();
        return $this;
    }

    /**
     * @return Collection<int, User>
     */
    public function getUser(): Collection
    {
        return $this->user;
    }

    public function addUser(User $user): self
    {
        if (!$this->user->contains($user)) {
            $this->user[] = $user;
        }

        return $this;
    }

    public function removeUser(User $user): self
    {
        $this->user->removeElement($user);

        return $this;
    }

    /**
     * @return Collection<int, Deputy>
     */
    public function getAllowedDeputies(): Collection
    {
        return $this->allowedDeputies;
    }

    public function addAllowedDeputy(Deputy $allowedDeputy): self
    {
        if (!$this->allowedDeputies->contains($allowedDeputy)) {
            $this->allowedDeputies[] = $allowedDeputy;
        }

        return $this;
    }

    public function removeAllowedDeputy(Deputy $allowedDeputy): self
    {
        $this->allowedDeputies->removeElement($allowedDeputy);

        return $this;
    }

    public function getServer(): ?Server
    {
        return $this->server;
    }

    public function setServer(?Server $server): self
    {
        $this->server = $server;

        return $this;
    }

    public function getUid(): ?string
    {
        return strtolower($this->uid ?? '');
    }

    public function setUid(string $uid): self
    {
        $this->uid = $uid;

        return $this;
    }

    public function getModerator(): ?User
    {
        return $this->moderator;
    }

    public function setModerator(?User $moderator): self
    {
        $this->moderator = $moderator;

        return $this;
    }

    public function getDuration(): ?float
    {
        return $this->duration;
    }

    public function setDuration(float $duration): self
    {
        $this->duration = $duration;

        return $this;
    }

    public function getSequence(): ?int
    {
        return $this->sequence;
    }

    public function setSequence(int $sequence): self
    {
        $this->sequence = $sequence;

        return $this;
    }

    public function getUidReal(): ?string
    {
        return $this->uidReal;
    }

    public function setUidReal(string $uidReal): self
    {
        $this->uidReal = $uidReal;

        return $this;
    }

    public function getOnlyRegisteredUsers(): ?bool
    {
        return $this->onlyRegisteredUsers;
    }

    public function setOnlyRegisteredUsers(bool $onlyRegisteredUsers): self
    {
        $this->onlyRegisteredUsers = $onlyRegisteredUsers;

        return $this;
    }

    public function getAgenda(): ?string
    {
        return $this->agenda;
    }

    public function setAgenda(?string $agenda): self
    {
        $this->agenda = $agenda;

        return $this;
    }

    /**
     * @return Collection<int, RoomsUser>
     */
    public function getUserAttributes(): Collection
    {
        return $this->userAttributes;
    }

    public function addUserAttribute(RoomsUser $userAttribute): self
    {
        if (!$this->userAttributes->contains($userAttribute)) {
            $this->userAttributes[] = $userAttribute;
            $userAttribute->setRoom($this);
        }

        return $this;
    }

    public function removeUserAttribute(RoomsUser $userAttribute): self
    {
        if ($this->userAttributes->removeElement($userAttribute)) {
            // set the owning side to null (unless already changed)
            if ($userAttribute->getRoom() === $this) {
                $userAttribute->setRoom(null);
            }
        }

        return $this;
    }

    public function getDissallowScreenshareGlobal(): ?bool
    {
        return $this->dissallowScreenshareGlobal;
    }

    public function setDissallowScreenshareGlobal(?bool $allowScreenshareGlobal): self
    {
        $this->dissallowScreenshareGlobal = $allowScreenshareGlobal;

        return $this;
    }

    public function getDissallowPrivateMessage(): ?bool
    {
        return $this->dissallowPrivateMessage;
    }

    public function setDissallowPrivateMessage(?bool $dissallowPrivateMessage): self
    {
        $this->dissallowPrivateMessage = $dissallowPrivateMessage;

        return $this;
    }

    public function getPublic(): ?bool
    {
        return $this->public;
    }

    public function setPublic(?bool $public): self
    {
        $this->public = $public;

        return $this;
    }

    public function getShowRoomOnJoinpage(): ?bool
    {
        return $this->showRoomOnJoinpage;
    }

    public function setShowRoomOnJoinpage(?bool $showRoomOnJoinpage): self
    {
        $this->showRoomOnJoinpage = $showRoomOnJoinpage;

        return $this;
    }

    public function getUidParticipant(): ?string
    {
        return $this->uidParticipant;
    }

    public function setUidParticipant(?string $uidParticipant): self
    {
        $this->uidParticipant = $uidParticipant;

        return $this;
    }

    public function getUidModerator(): ?string
    {
        return $this->uidModerator;
    }

    public function setUidModerator(?string $uidModerator): self
    {
        $this->uidModerator = $uidModerator;

        return $this;
    }

    /**
     * @return Collection<int, Subscriber>
     */
    public function getSubscribers(): Collection
    {
        return $this->subscribers;
    }

    public function addSubscriber(Subscriber $subscriber): self
    {
        if (!$this->subscribers->contains($subscriber)) {
            $this->subscribers[] = $subscriber;
            $subscriber->setRoom($this);
        }

        return $this;
    }

    public function removeSubscriber(Subscriber $subscriber): self
    {
        if ($this->subscribers->removeElement($subscriber)) {
            // set the owning side to null (unless already changed)
            if ($subscriber->getRoom() === $this) {
                $subscriber->setRoom(null);
            }
        }

        return $this;
    }

    public function getMaxParticipants(): ?int
    {
        return $this->maxParticipants;
    }

    public function setMaxParticipants(?int $maxParticipants): self
    {
        $this->maxParticipants = $maxParticipants;

        return $this;
    }

    /**
     * @return Collection<int, Scheduling>
     */
    public function getSchedulings(): Collection
    {
        return $this->schedulings;
    }

    public function addScheduling(Scheduling $scheduling): self
    {
        if (!$this->schedulings->contains($scheduling)) {
            $this->schedulings[] = $scheduling;
            $scheduling->setRoom($this);
        }

        return $this;
    }

    public function removeScheduling(Scheduling $scheduling): self
    {
        if ($this->schedulings->removeElement($scheduling)) {
            // set the owning side to null (unless already changed)
            if ($scheduling->getRoom() === $this) {
                $scheduling->setRoom(null);
            }
        }

        return $this;
    }

    public function getScheduleMeeting(): ?bool
    {
        return $this->scheduleMeeting;
    }

    public function setScheduleMeeting(?bool $scheduleMeeting): self
    {
        $this->scheduleMeeting = $scheduleMeeting;

        return $this;
    }

    public function getWaitinglist(): ?bool
    {
        return $this->waitinglist;
    }

    public function setWaitinglist(?bool $waitinglist): self
    {
        $this->waitinglist = $waitinglist;

        return $this;
    }

    /**
     * @return Collection<int, Waitinglist>
     */
    public function getWaitinglists(): Collection
    {
        return $this->waitinglists;
    }

    public function addWaitinglist(Waitinglist $waitinglist): self
    {
        if (!$this->waitinglists->contains($waitinglist)) {
            $this->waitinglists[] = $waitinglist;
            $waitinglist->setRoom($this);
        }

        return $this;
    }

    public function removeWaitinglist(Waitinglist $waitinglist): self
    {
        if ($this->waitinglists->removeElement($waitinglist)) {
            // set the owning side to null (unless already changed)
            if ($waitinglist->getRoom() === $this) {
                $waitinglist->setRoom(null);
            }
        }

        return $this;
    }

    public function getRepeater(): ?Repeat
    {
        return $this->repeater;
    }

    public function setRepeater(?Repeat $repeater): self
    {
        $this->repeater = $repeater;

        return $this;
    }

    public function getRepeaterRemoved(): ?bool
    {
        return $this->repeaterRemoved;
    }

    public function setRepeaterRemoved(?bool $repeaterRemoved): self
    {
        $this->repeaterRemoved = $repeaterRemoved;

        return $this;
    }

    public function getRepeaterProtoype(): ?Repeat
    {
        return $this->repeaterProtoype;
    }

    public function setRepeaterProtoype(Repeat $repeaterProtoype): self
    {
        // set the owning side of the relation if necessary
        if ($repeaterProtoype->getPrototyp() !== $this) {
            $repeaterProtoype->setPrototyp($this);
        }

        $this->repeaterProtoype = $repeaterProtoype;

        return $this;
    }

    /**
     * @return Collection<int, User>
     */
    public function getPrototypeUsers(): Collection
    {
        return $this->prototypeUsers;
    }

    public function addPrototypeUser(User $prototypeUser): self
    {
        if (!$this->prototypeUsers->contains($prototypeUser)) {
            $this->prototypeUsers[] = $prototypeUser;
        }

        return $this;
    }

    public function removePrototypeUser(User $prototypeUser): self
    {
        $this->prototypeUsers->removeElement($prototypeUser);

        return $this;
    }

    public function getPersistantRoom(): ?bool
    {
        return $this->persistantRoom;
    }

    public function setPersistantRoom(?bool $persistantRoom): self
    {
        $this->persistantRoom = $persistantRoom;

        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): self
    {
        $this->slug = $slug;

        return $this;
    }

    public function getTotalOpenRooms(): ?bool
    {
        return $this->totalOpenRooms;
    }

    public function setTotalOpenRooms(?bool $totalOpenRooms): self
    {
        $this->totalOpenRooms = $totalOpenRooms;

        return $this;
    }

    public function getTotalOpenRoomsOpenTime(): ?int
    {
        return $this->totalOpenRoomsOpenTime;
    }

    public function setTotalOpenRoomsOpenTime(?int $totalOpenRoomsOpenTime): self
    {
        $this->totalOpenRoomsOpenTime = $totalOpenRoomsOpenTime;

        return $this;
    }

    public function getTimeZone(): ?string
    {
        return $this->timeZone;
    }

    public function setTimeZone(?string $timeZone): self
    {
        $this->timeZone = $timeZone;
        $this->setUTCTime();
        return $this;
    }

    public function getTimeZoneAuto(): ?string
    {
        if ($this->timeZone) {
            return $this->timeZone;
        }

        return $this->moderator->getTimeZone();
    }

    public function getStartwithTimeZone(?User $user): ?\DateTimeImmutable
    {
        if ($this->timeZone && $user && $user->getTimeZone()) {
            $data       = new \DateTimeImmutable($this->start->format('Y-m-d H:i:s'), new \DateTimeZone($this->timeZone));
            $laTimezone = new \DateTimeZone($user->getTimeZone());
            $data       = $data->setTimezone($laTimezone);
            return $data;
        }

        return $this->start;
    }

    public function getEndwithTimeZone(?User $user): ?\DateTimeImmutable
    {
        if ($this->timeZone && $user && $user->getTimeZone()) {
            $data       = new \DateTimeImmutable($this->enddate->format('Y-m-d H:i:s'), new \DateTimeZone($this->timeZone));
            $laTimezone = new \DateTimeZone($user->getTimeZone());
            $data       = $data->setTimezone($laTimezone);
            return $data;
        }

        return $this->enddate;
    }

    public function getStartUtc(): ?\DateTimeImmutable
    {
        return $this->startUtc ? new \DateTimeImmutable($this->startUtc->format('Y-m-d H:i:s'), new \DateTimeZone('utc')) : null;
    }


    public function setStartUtc(?\DateTimeImmutable $startUtc): self
    {
        $this->startUtc = $startUtc;

        return $this;
    }

    public function getEndDateUtc(): ?\DateTimeImmutable
    {
        return $this->endDateUtc ? new \DateTimeImmutable($this->endDateUtc->format('Y-m-d H:i:s'), new \DateTimeZone('utc')) : null;
    }

    public function setEndDateUtc(?\DateTimeImmutable $endDateUtc): self
    {
        $this->endDateUtc = $endDateUtc;

        return $this;
    }

    /**
     * @return Collection<int, User>
     */
    public function getFavoriteUsers(): Collection
    {
        return $this->favoriteUsers;
    }

    public function addFavoriteUser(User $favoriteUser): self
    {
        if (!$this->favoriteUsers->contains($favoriteUser)) {
            $this->favoriteUsers[] = $favoriteUser;
            $favoriteUser->addFavorite($this);
        }

        return $this;
    }

    public function removeFavoriteUser(User $favoriteUser): self
    {
        if ($this->favoriteUsers->removeElement($favoriteUser)) {
            $favoriteUser->removeFavorite($this);
        }

        return $this;
    }

    public function getLobby(): ?bool
    {
        return $this->lobby;
    }

    public function setLobby(?bool $lobby): self
    {
        $this->lobby = $lobby;

        return $this;
    }

    /**
     * @return Collection<int, LobbyWaitungUser>
     */
    public function getLobbyWaitungUsers(): Collection
    {
        return $this->lobbyWaitungUsers;
    }

    public function addLobbyWaitungUser(LobbyWaitungUser $lobbyWaitungUser): self
    {
        if (!$this->lobbyWaitungUsers->contains($lobbyWaitungUser)) {
            $this->lobbyWaitungUsers[] = $lobbyWaitungUser;
            $lobbyWaitungUser->setRoom($this);
        }

        return $this;
    }

    public function removeLobbyWaitungUser(LobbyWaitungUser $lobbyWaitungUser): self
    {
        if ($this->lobbyWaitungUsers->removeElement($lobbyWaitungUser)) {
            // set the owning side to null (unless already changed)
            if ($lobbyWaitungUser->getRoom() === $this) {
                $lobbyWaitungUser->setRoom(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, RoomStatus>
     */
    public function getRoomstatuses(): Collection
    {
        return $this->roomstatuses;
    }

    public function addRoomstatus(RoomStatus $roomstatus): self
    {
        if (!$this->roomstatuses->contains($roomstatus)) {
            $this->roomstatuses[] = $roomstatus;
            $roomstatus->setRoom($this);
        }

        return $this;
    }

    public function removeRoomstatus(RoomStatus $roomstatus): self
    {
        if ($this->roomstatuses->removeElement($roomstatus)) {
            // set the owning side to null (unless already changed)
            if ($roomstatus->getRoom() === $this) {
                $roomstatus->setRoom(null);
            }
        }

        return $this;
    }

    public function getCallerRoom(): ?CallerRoom
    {
        return $this->callerRoom;
    }

    public function setCallerRoom(CallerRoom $callerRoom): self
    {
        // set the owning side of the relation if necessary
        if ($callerRoom->getRoom() !== $this) {
            $callerRoom->setRoom($this);
        }

        $this->callerRoom = $callerRoom;

        return $this;
    }

    public function getStartTimestamp(): ?int
    {
        return $this->startTimestamp;
    }

    public function setStartTimestamp(?int $startTimestamp): self
    {
        $this->startTimestamp = $startTimestamp;

        return $this;
    }

    public function getEndTimestamp(): ?int
    {
        return $this->endTimestamp;
    }

    public function setEndTimestamp(?int $endTimestamp): self
    {
        $this->endTimestamp = $endTimestamp;

        return $this;
    }

    /**
     * @return Collection<int, CallerId>
     */
    public function getCallerIds(): Collection
    {
        return $this->callerIds;
    }

    public function addCallerId(CallerId $callerId): self
    {
        if (!$this->callerIds->contains($callerId)) {
            $this->callerIds[] = $callerId;
            $callerId->setRoom($this);
        }

        return $this;
    }

    public function removeCallerId(CallerId $callerId): self
    {
        if ($this->callerIds->removeElement($callerId)) {
            // set the owning side to null (unless already changed)
            if ($callerId->getRoom() === $this) {
                $callerId->setRoom(null);
            }
        }

        return $this;
    }

    public function getTag(): ?Tag
    {
        return $this->tag;
    }

    public function setTag(?Tag $tag): self
    {
        $this->tag = $tag;

        return $this;
    }

    public function getHostUrl(): ?string
    {
        return $this->hostUrl;
    }

    public function setHostUrl(?string $hostUrl): self
    {
        $this->hostUrl = $hostUrl;

        return $this;
    }

    public function getSecondaryName(): ?string
    {
        return $this->secondaryName;
    }

    public function setSecondaryName(?string $secondaryName): self
    {
        $this->secondaryName = $secondaryName;

        return $this;
    }

    /**
     * @return Collection<int, CalloutSession>
     */
    public function getCalloutSessions(): Collection
    {
        return $this->calloutSessions;
    }

    public function addCalloutSession(CalloutSession $calloutSession): self
    {
        if (!$this->calloutSessions->contains($calloutSession)) {
            $this->calloutSessions[] = $calloutSession;
            $calloutSession->setRoom($this);
        }

        return $this;
    }

    public function removeCalloutSession(CalloutSession $calloutSession): self
    {
        if ($this->calloutSessions->removeElement($calloutSession)) {
            // set the owning side to null (unless already changed)
            if ($calloutSession->getRoom() === $this) {
                $calloutSession->setRoom(null);
            }
        }

        return $this;
    }

    public function getCreator(): ?User
    {
        return $this->creator;
    }

    public function setCreator(?User $creator): self
    {
        $this->creator = $creator;

        return $this;
    }

    /**
     * @return Collection<int, Log>
     */
    public function getLogs(): Collection
    {
        return $this->logs;
    }

    public function addLog(Log $log): self
    {
        if (!$this->logs->contains($log)) {
            $this->logs->add($log);
            $log->setRoom($this);
        }

        return $this;
    }

    public function removeLog(Log $log): self
    {
        if ($this->logs->removeElement($log)) {
            // set the owning side to null (unless already changed)
            if ($log->getRoom() === $this) {
                $log->setRoom(null);
            }
        }

        return $this;
    }

    public function getAllowMaybeOption(): bool
    {
        return $this->allowMaybeOption;
    }

    public function setAllowMaybeOption(bool $allowMaybeOption): self
    {
        $this->allowMaybeOption = $allowMaybeOption;

        return $this;
    }

    public function getMaxUser(): ?int
    {
        return $this->maxUser;
    }

    public function setMaxUser(?int $maxUser): static
    {
        $this->maxUser = $maxUser;

        return $this;
    }

    /**
     * @return Collection<int, UploadedRecording>
     */
    public function getUploadedRecordings(): Collection
    {
        return $this->uploadedRecordings;
    }

    public function addUploadedRecording(UploadedRecording $uploadedRecording): static
    {
        if (!$this->uploadedRecordings->contains($uploadedRecording)) {
            $this->uploadedRecordings->add($uploadedRecording);
            $uploadedRecording->setRoom($this);
        }

        return $this;
    }

    public function removeUploadedRecording(UploadedRecording $uploadedRecording): static
    {
        if ($this->uploadedRecordings->removeElement($uploadedRecording)) {
            // set the owning side to null (unless already changed)
            if ($uploadedRecording->getRoom() === $this) {
                $uploadedRecording->setRoom(null);
            }
        }

        return $this;
    }

    public function isDisableSelfSubscriptionDoubleOptIn(): ?bool
    {
        return $this->disableSelfSubscriptionDoubleOptIn;
    }

    public function setDisableSelfSubscriptionDoubleOptIn(?bool $disableSelfSubscriptionDoubleOptIn): static
    {
        $this->disableSelfSubscriptionDoubleOptIn = $disableSelfSubscriptionDoubleOptIn;

        return $this;
    }

    /**
     * @return Collection<int, Recording>
     */
    public function getLiveKitRecordings(): Collection
    {
        return $this->liveKitRecordings;
    }

    public function addLiveKitRecording(Recording $liveKitRecording): static
    {
        if (!$this->liveKitRecordings->contains($liveKitRecording)) {
            $this->liveKitRecordings->add($liveKitRecording);
            $liveKitRecording->setRoom($this);
        }

        return $this;
    }

    public function removeLiveKitRecording(Recording $liveKitRecording): static
    {
        if ($this->liveKitRecordings->removeElement($liveKitRecording)) {
            // set the owning side to null (unless already changed)
            if ($liveKitRecording->getRoom() === $this) {
                $liveKitRecording->setRoom(null);
            }
        }

        return $this;
    }

    public function getCalendlyUri(): ?string
    {
        return $this->calendly_uri;
    }

    public function setCalendlyUri(?string $calendly_uri): static
    {
        $this->calendly_uri = $calendly_uri;

        return $this;
    }

    public function getOriginalServer(): ?Server
    {
        return $this->originalServer;
    }

    public function setOriginalServer(?Server $originalServer): static
    {
        $this->originalServer = $originalServer;

        return $this;
    }

    /**
     * @return Collection<int, Transcription>
     */
    public function getTranscriptions(): Collection
    {
        return $this->transcriptions;
    }

    public function addTranscription(Transcription $transcription): static
    {
        if (!$this->transcriptions->contains($transcription)) {
            $this->transcriptions->add($transcription);
            $transcription->setRoom($this);
        }

        return $this;
    }

    public function removeTranscription(Transcription $transcription): static
    {
        if ($this->transcriptions->removeElement($transcription)) {
            // set the owning side to null (unless already changed)
            if ($transcription->getRoom() === $this) {
                $transcription->setRoom(null);
            }
        }

        return $this;
    }

    public function isE2EEEnabled(): bool
    {
        return $this->isE2EEEnabled;
    }

    public function setIsE2EEEnabled(bool $isE2EEEnabled): static
    {
        $this->isE2EEEnabled = $isE2EEEnabled;

        return $this;
    }

    public function isE2EEActive(): bool
    {
        return $this->isE2EEEnabled || (bool)$this->server?->isEnforceE2e();
    }

    public function isFastConference(): ?bool
    {
        return $this->isFastConference;
    }

    public function setIsFastConference(?bool $isFastConference): static
    {
        $this->isFastConference = $isFastConference;

        return $this;
    }

    public function isEnableTranscription(): bool
    {
        return $this->enableTranscription;
    }

    public function setEnableTranscription(bool $enableTranscription): static
    {
        $this->enableTranscription = $enableTranscription;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    #[ORM\PrePersist]
    public function setCreatedAtValue(): void
    {
        $this->createdAt ??= new DateTimeImmutable();
    }

    /**
     * @return Collection<int, ProvisionerRecord>
     */
    public function getProvisionerRecords(): Collection
    {
        return $this->provisionerRecords;
    }

    public function addProvisionerRecord(ProvisionerRecord $provisionerRecord): static
    {
        if (!$this->provisionerRecords->contains($provisionerRecord)) {
            $this->provisionerRecords->add($provisionerRecord);
            $provisionerRecord->setRoom($this);
        }

        return $this;
    }

    public function removeProvisionerRecord(ProvisionerRecord $provisionerRecord): static
    {
        if ($this->provisionerRecords->removeElement($provisionerRecord)) {
            // set the owning side to null (unless already changed)
            if ($provisionerRecord->getRoom() === $this) {
                $provisionerRecord->setRoom(null);
            }
        }

        return $this;
    }
}
