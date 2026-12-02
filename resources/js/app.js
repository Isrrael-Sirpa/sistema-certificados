import {
    Activity,
    AlignCenter,
    AlignLeft,
    AlignRight,
    AlertCircle,
    AlertTriangle,
    ArrowDownToLine,
    ArrowLeft,
    ArrowRight,
    ArrowUp,
    ArrowDown,
    ArrowUpRight,
    Award,
    Ban,
    Bell,
    Building,
    BookOpen,
    Building2,
    CalendarDays,
    Camera,
    Check,
    CheckCircle2,
    ChartNoAxesColumnIncreasing,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ChevronUp,
    ChevronsLeft,
    ChevronsRight,
    CircleHelp,
    CircleMinus,
    CirclePlus,
    Circle,
    ClipboardList,
    Columns2,
    Clock3,
    CloudUpload,
    Code,
    Copy,
    CornerUpLeft,
    CornerUpRight,
    createElement,
    createIcons,
    Download,
    Edit3,
    ExternalLink,
    Eye,
    EyeOff,
    FileArchive,
    FileCheck2,
    FileClock,
    FileDown,
    FilePlus2,
    FilePenLine,
    FileText,
    Filter,
    Fingerprint,
    FolderOpen,
    Folder,
    Globe2,
    GraduationCap,
    HardDrive,
    Hash,
    Hourglass,
    House,
    IdCard,
    Inbox,
    Infinity,
    Image,
    Info,
    KeyRound,
    Landmark,
    LayoutDashboard,
    Link,
    LetterText,
    Lightbulb,
    ListChecks,
    LoaderCircle,
    LockKeyhole,
    LogIn,
    LogOut,
    Menu,
    Minus,
    MapPin,
    Monitor,
    MoreHorizontal,
    Paperclip,
    Package,
    Pencil,
    PencilLine,
    Plus,
    Printer,
    QrCode,
    Rocket,
    RefreshCcw,
    RotateCcw,
    Save,
    Search,
    ScrollText,
    Settings,
    Shield,
    ShieldCheck,
    SlidersHorizontal,
    Sparkles,
    SquarePen,
    Smartphone,
    Star,
    TableProperties,
    Trash2,
    UnlockKeyhole,
    Upload,
    User,
    UserRound,
    UserCog,
    Users,
    UsersRound,
    Trophy,
    TextInitial,
    Zap,
    Snowflake,
    X,
    ZoomIn,
    ZoomOut,
    Palette,
    Droplet,
    Shuffle,
    WandSparkles,
} from 'lucide';

const icons = {
    Activity,
    AlignCenter,
    AlignLeft,
    AlignRight,
    AlertCircle,
    AlertTriangle,
    ArrowDownToLine,
    ArrowLeft,
    ArrowRight,
    ArrowUp,
    ArrowDown,
    ArrowUpRight,
    Award,
    Ban,
    Bell,
    BookOpen,
    Building2,
    CalendarDays,
    Camera,
    Check,
    CheckCircle2,
    ChartNoAxesColumnIncreasing,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ChevronUp,
    ChevronsLeft,
    ChevronsRight,
    CircleHelp,
    CircleMinus,
    CirclePlus,
    Circle,
    ClipboardList,
    Columns2,
    Clock3,
    CloudUpload,
    Code,
    Copy,
    CornerUpLeft,
    CornerUpRight,
    Download,
    Edit3,
    ExternalLink,
    Eye,
    EyeOff,
    FileArchive,
    FileCheck2,
    FileClock,
    FileDown,
    FilePlus2,
    FilePenLine,
    FileText,
    Filter,
    Fingerprint,
    FolderOpen,
    Folder,
    Globe2,
    GraduationCap,
    HardDrive,
    Hash,
    Hourglass,
    House,
    IdCard,
    Inbox,
    Infinity,
    Image,
    Info,
    KeyRound,
    Landmark,
    LayoutDashboard,
    Link,
    LetterText,
    Lightbulb,
    ListChecks,
    LoaderCircle,
    LockKeyhole,
    LogIn,
    LogOut,
    Menu,
    Minus,
    MapPin,
    Monitor,
    MoreHorizontal,
    Paperclip,
    Package,
    Palette,
    Pencil,
    PencilLine,
    Plus,
    Printer,
    QrCode,
    Rocket,
    RefreshCcw,
    RotateCcw,
    Save,
    Search,
    ScrollText,
    Settings,
    Shield,
    ShieldCheck,
    SlidersHorizontal,
    Sparkles,
    SquarePen,
    Smartphone,
    Star,
    TableProperties,
    Trash2,
    UnlockKeyhole,
    Upload,
    User,
    UserCog,
    Users,
    UsersRound,
    Trophy,
    TextInitial,
    UserRound,
    Building,
    Zap,
    Snowflake,
    X,
    ZoomIn,
    ZoomOut,
    Droplet,
    Shuffle,
    WandSparkles,
};

const iconsByName = Object.fromEntries(
    Object.entries(icons).map(([key, icon]) => [key.replace(/([a-z])([A-Z])/g, '$1-$2').replace(/([A-Za-z])([0-9])/g, '$1-$2').toLowerCase(), icon]),
);

window.lucideIconSvg = (name, className = 'size-4') => {
    const icon = iconsByName[name];

    if (!icon) {
        return '';
    }

    return createElement(icon, {
        class: `lucide lucide-${name} ${className}`,
        'stroke-width': 1.8,
    }).outerHTML;
};

window.tableOverflowHint = () => ({
    hasOverflow: false,
    hasPendingScroll: false,
    resizeObserver: null,
    measure() {
        const container = this.$el;
        this.hasOverflow = container.scrollWidth > container.clientWidth;
        this.hasPendingScroll = this.hasOverflow
            && container.scrollLeft + container.clientWidth < container.scrollWidth - 1;
    },
    init() {
        this.onResize = () => this.measure();
        this.$nextTick(() => this.measure());
        this.$el.addEventListener('scroll', this.onResize, { passive: true });
        window.addEventListener('resize', this.onResize, { passive: true });

        if (typeof ResizeObserver !== 'undefined') {
            this.resizeObserver = new ResizeObserver(this.onResize);
            this.resizeObserver.observe(this.$el);
            const table = this.$el.querySelector('table');
            if (table) { this.resizeObserver.observe(table); }
        }
    },
    destroy() {
        this.resizeObserver?.disconnect();
        this.$el.removeEventListener('scroll', this.onResize);
        window.removeEventListener('resize', this.onResize);
    },
});

let iconsRenderedForCurrentPage = false;

const renderIcons = () => {
    if (iconsRenderedForCurrentPage) {
        return;
    }

    iconsRenderedForCurrentPage = true;

    createIcons({
        icons,
        attrs: { 'stroke-width': 1.8 },
        inTemplates: true,
    });
};

document.addEventListener('livewire:navigating', () => {
    iconsRenderedForCurrentPage = false;
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', renderIcons, { once: true });
} else {
    renderIcons();
}

document.addEventListener('livewire:navigated', renderIcons);
