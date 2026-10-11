import { ArrowUUpLeft, Eraser, PencilSimple, Trash } from '@phosphor-icons/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

const COLORS = ['#1f2937', '#2fbf71', '#146b45', '#ef4444', '#2563eb', '#f59e0b', '#9333ea', '#db2777'];
const SIZES = [2, 4, 8, 14];

/**
 * A responsive pen/paint surface built on a single <canvas>.
 *
 * It reports the drawing as a PNG data URL through `onChange`, supports
 * undo/clear, and re-renders cleanly on resize by restoring its last
 * snapshot. Works with mouse, touch and stylus via pointer events.
 */
export default function DrawingPad({
    value = null,
    onChange,
    height = 320,
    readOnly = false,
    className,
    ariaLabel = 'Drawing canvas',
}: {
    value?: string | null;
    onChange?: (dataUrl: string) => void;
    height?: number;
    readOnly?: boolean;
    className?: string;
    ariaLabel?: string;
}) {
    const containerRef = useRef<HTMLDivElement>(null);
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const drawingRef = useRef(false);
    const lastPointRef = useRef<{ x: number; y: number } | null>(null);
    const snapshotRef = useRef<string | null>(value);
    const emittedRef = useRef<string | null>(value ?? null);
    const historyRef = useRef<string[]>([]);

    const [color, setColor] = useState(COLORS[0]);
    const [size, setSize] = useState(SIZES[1]);
    const [tool, setTool] = useState<'pen' | 'eraser'>('pen');
    const [canUndo, setCanUndo] = useState(false);

    const getContext = useCallback(() => canvasRef.current?.getContext('2d') ?? null, []);

    const restore = useCallback((url: string | null) => {
        const canvas = canvasRef.current;
        const context = canvas?.getContext('2d');

        if (!canvas || !context) return;

        context.save();
        context.setTransform(1, 0, 0, 1, 0, 0);
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.restore();

        if (url && url.startsWith('data:image')) {
            const image = new Image();
            image.onload = () => {
                const dpr = window.devicePixelRatio || 1;
                context.drawImage(image, 0, 0, canvas.width / dpr, canvas.height / dpr);
            };
            image.src = url;
        }
    }, []);

    // Size the backing store to the device pixel ratio and keep it in sync.
    useEffect(() => {
        const container = containerRef.current;
        const canvas = canvasRef.current;

        if (!container || !canvas) return;

        const resize = () => {
            const rect = container.getBoundingClientRect();
            const dpr = window.devicePixelRatio || 1;
            const width = Math.max(1, Math.floor(rect.width));
            const heightPx = Math.max(1, Math.floor(rect.height));

            canvas.width = Math.floor(width * dpr);
            canvas.height = Math.floor(heightPx * dpr);
            canvas.style.width = `${width}px`;
            canvas.style.height = `${heightPx}px`;

            canvas.getContext('2d')?.setTransform(dpr, 0, 0, dpr, 0, 0);
            restore(snapshotRef.current);
        };

        resize();

        const observer = new ResizeObserver(resize);
        observer.observe(container);

        return () => observer.disconnect();
    }, [restore]);

    // Load an externally supplied drawing (e.g. a saved notebook page).
    useEffect(() => {
        const incoming = value ?? '';

        if (incoming === (emittedRef.current ?? '')) return;
        if (incoming !== '' && incoming === snapshotRef.current) return;

        snapshotRef.current = incoming === '' ? null : incoming;
        emittedRef.current = incoming === '' ? '' : incoming;
        historyRef.current = [];
        setCanUndo(false);
        restore(snapshotRef.current);
    }, [value, restore]);

    const commit = () => {
        const canvas = canvasRef.current;

        if (!canvas) return;

        const url = canvas.toDataURL('image/png');
        snapshotRef.current = url;
        emittedRef.current = url;
        onChange?.(url);
    };

    const position = (event: React.PointerEvent<HTMLCanvasElement>) => {
        const rect = event.currentTarget.getBoundingClientRect();

        return { x: event.clientX - rect.left, y: event.clientY - rect.top };
    };

    const beginStroke = (event: React.PointerEvent<HTMLCanvasElement>) => {
        if (readOnly) return;

        const context = getContext();

        if (!context) return;

        event.currentTarget.setPointerCapture?.(event.pointerId);
        drawingRef.current = true;

        historyRef.current.push(snapshotRef.current ?? '');

        if (historyRef.current.length > 40) {
            historyRef.current.shift();
        }

        setCanUndo(true);

        const point = position(event);
        context.strokeStyle = tool === 'eraser' ? '#ffffff' : color;
        context.lineWidth = tool === 'eraser' ? size * 3 : size;
        context.lineCap = 'round';
        context.lineJoin = 'round';
        context.beginPath();
        context.moveTo(point.x, point.y);
        context.lineTo(point.x + 0.01, point.y);
        context.stroke();
        lastPointRef.current = point;
    };

    const moveStroke = (event: React.PointerEvent<HTMLCanvasElement>) => {
        if (!drawingRef.current) return;

        event.preventDefault();

        const context = getContext();
        const last = lastPointRef.current;

        if (!context || !last) return;

        const point = position(event);
        context.beginPath();
        context.moveTo(last.x, last.y);
        context.lineTo(point.x, point.y);
        context.stroke();
        lastPointRef.current = point;
    };

    const endStroke = () => {
        if (!drawingRef.current) return;

        drawingRef.current = false;
        lastPointRef.current = null;
        commit();
    };

    const undo = () => {
        const previous = historyRef.current.pop();

        if (previous === undefined) return;

        snapshotRef.current = previous || null;
        emittedRef.current = previous || null;
        restore(snapshotRef.current);
        setCanUndo(historyRef.current.length > 0);
        onChange?.(previous ?? '');
    };

    const clear = () => {
        if (readOnly) return;

        historyRef.current.push(snapshotRef.current ?? '');

        if (historyRef.current.length > 40) {
            historyRef.current.shift();
        }

        setCanUndo(true);
        snapshotRef.current = null;
        emittedRef.current = '';
        restore(null);
        onChange?.('');
    };

    return (
        <div className={cn('space-y-2', className)}>
            <div className="flex flex-wrap items-center gap-2">
                <div className="flex items-center gap-1 rounded-full border border-line bg-white p-1">
                    <ToolButton
                        active={tool === 'pen'}
                        label="Pen"
                        onClick={() => setTool('pen')}
                        icon={<PencilSimple size={16} weight="duotone" />}
                    />
                    <ToolButton
                        active={tool === 'eraser'}
                        label="Eraser"
                        onClick={() => setTool('eraser')}
                        icon={<Eraser size={16} weight="duotone" />}
                    />
                </div>

                <div className="flex items-center gap-1.5" role="group" aria-label="Pen colours">
                    {COLORS.map((swatch) => (
                        <button
                            key={swatch}
                            type="button"
                            aria-label={`Use colour ${swatch}`}
                            aria-pressed={tool === 'pen' && color === swatch}
                            onClick={() => {
                                setColor(swatch);
                                setTool('pen');
                            }}
                            className={cn(
                                'h-7 w-7 rounded-full border transition',
                                tool === 'pen' && color === swatch
                                    ? 'border-ink ring-2 ring-primary/40'
                                    : 'border-line hover:scale-110',
                            )}
                            style={{ backgroundColor: swatch }}
                        />
                    ))}
                </div>

                <div className="flex items-center gap-1 rounded-full border border-line bg-white p-1" role="group" aria-label="Pen size">
                    {SIZES.map((option) => (
                        <button
                            key={option}
                            type="button"
                            aria-label={`Pen size ${option}`}
                            aria-pressed={size === option}
                            onClick={() => setSize(option)}
                            className={cn(
                                'flex h-7 w-7 items-center justify-center rounded-full transition',
                                size === option ? 'bg-primary-light' : 'hover:bg-canvas',
                            )}
                        >
                            <span
                                className="rounded-full bg-ink"
                                style={{ width: Math.max(4, option), height: Math.max(4, option) }}
                            />
                        </button>
                    ))}
                </div>

                <div className="ml-auto flex items-center gap-2">
                    <button
                        type="button"
                        onClick={undo}
                        disabled={!canUndo || readOnly}
                        className="inline-flex items-center gap-1 rounded-full border border-line bg-white px-3 py-1.5 text-xs font-bold text-ink transition hover:border-primary/50 disabled:opacity-40"
                    >
                        <ArrowUUpLeft size={14} weight="duotone" /> Undo
                    </button>
                    <button
                        type="button"
                        onClick={clear}
                        disabled={readOnly}
                        className="inline-flex items-center gap-1 rounded-full border border-line bg-white px-3 py-1.5 text-xs font-bold text-red-600 transition hover:border-red-300 disabled:opacity-40"
                    >
                        <Trash size={14} weight="duotone" /> Clear
                    </button>
                </div>
            </div>

            <div
                ref={containerRef}
                style={{ height }}
                className="relative w-full overflow-hidden rounded-2xl border border-line bg-white shadow-card"
            >
                <canvas
                    ref={canvasRef}
                    role="img"
                    aria-label={ariaLabel}
                    className={cn('absolute inset-0 h-full w-full touch-none', readOnly ? 'cursor-default' : 'cursor-crosshair')}
                    onPointerDown={beginStroke}
                    onPointerMove={moveStroke}
                    onPointerUp={endStroke}
                    onPointerLeave={endStroke}
                    onPointerCancel={endStroke}
                />
            </div>
        </div>
    );
}

function ToolButton({
    active,
    label,
    icon,
    onClick,
}: {
    active: boolean;
    label: string;
    icon: React.ReactNode;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            aria-label={label}
            aria-pressed={active}
            onClick={onClick}
            className={cn(
                'flex h-7 w-7 items-center justify-center rounded-full transition',
                active ? 'bg-primary-light text-primary-dark' : 'text-muted hover:bg-canvas',
            )}
        >
            {icon}
        </button>
    );
}
