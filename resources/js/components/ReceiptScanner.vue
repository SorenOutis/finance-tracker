<script setup lang="ts">
import { Camera, X, Image, Check, Trash2, AlertCircle } from 'lucide-vue-next';
import { ref, onMounted, onUnmounted, watch } from 'vue';

const emit = defineEmits<{
    (e: 'captured', data: { photoBlob: Blob; previewUrl: string }): void;
    (e: 'clear'): void;
}>();

const props = defineProps<{
    receiptPreview?: string | null;
}>();

// State
const mode = ref<'idle' | 'camera' | 'gallery' | 'preview'>('idle');
const stream = ref<MediaStream | null>(null);
const videoRef = ref<HTMLVideoElement | null>(null);
const canvasRef = ref<HTMLCanvasElement | null>(null);
const capturedImage = ref<string | null>(props.receiptPreview || null);
const capturedBlob = ref<Blob | null>(null);
const hasCamera = ref(false);
const errorMsg = ref('');

// Check camera availability
onMounted(async () => {
    try {
        const devices = await navigator.mediaDevices?.enumerateDevices();
        hasCamera.value =
            devices?.some((d) => d.kind === 'videoinput') ?? false;
    } catch {
        hasCamera.value = false;
    }
});

// Cleanup camera on unmount
onUnmounted(() => {
    stopCamera();
});

const stopCamera = () => {
    if (stream.value) {
        stream.value.getTracks().forEach((t) => t.stop());
        stream.value = null;
    }
};

const startCamera = async () => {
    errorMsg.value = '';
    try {
        // Prefer rear camera on mobile, fallback to any camera
        const constraints: MediaStreamConstraints = {
            video: {
                facingMode: 'environment',
                width: { ideal: 1920 },
                height: { ideal: 1080 },
            },
            audio: false,
        };

        stream.value = await navigator.mediaDevices.getUserMedia(constraints);
        mode.value = 'camera';

        // Wait for next tick to ensure video element is mounted
        setTimeout(() => {
            if (videoRef.value) {
                videoRef.value.srcObject = stream.value;
                videoRef.value.play();
            }
        }, 50);
    } catch (err: any) {
        errorMsg.value = err.message?.includes('NotAllowed')
            ? 'Camera permission denied. Please allow camera access or upload a photo instead.'
            : 'Could not access camera. Try uploading a photo instead.';
        mode.value = 'idle';
    }
};

const capturePhoto = () => {
    if (!videoRef.value || !canvasRef.value) return;

    const video = videoRef.value;
    const canvas = canvasRef.value;

    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;

    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    ctx.drawImage(video, 0, 0);

    canvas.toBlob(
        (blob) => {
            if (!blob) return;
            // Convert Blob to File so Laravel's hasFile() can detect it properly
            const file = new File([blob], `receipt-${Date.now()}.jpg`, {
                type: 'image/jpeg',
            });
            capturedBlob.value = file;
            capturedImage.value = canvas.toDataURL('image/jpeg', 0.85);
            mode.value = 'preview';
            stopCamera();
            emit('captured', {
                photoBlob: file,
                previewUrl: capturedImage.value,
            });
        },
        'image/jpeg',
        0.85,
    );
};

const handleFileUpload = (e: Event) => {
    const input = e.target as HTMLInputElement;
    if (!input.files?.length) return;

    const file = input.files[0];

    // Validate file type
    if (!file.type.startsWith('image/')) {
        errorMsg.value = 'Please select an image file.';
        return;
    }

    // Validate file size (max 10MB)
    if (file.size > 10 * 1024 * 1024) {
        errorMsg.value = 'Image too large. Please select a file under 10MB.';
        return;
    }

    errorMsg.value = '';
    capturedBlob.value = file;
    capturedImage.value = URL.createObjectURL(file);
    mode.value = 'preview';
    emit('captured', {
        photoBlob: file,
        previewUrl: capturedImage.value,
    });

    // Reset input so the same file can be re-selected
    input.value = '';
};

const clearPhoto = () => {
    capturedImage.value = null;
    capturedBlob.value = null;
    mode.value = 'idle';
    emit('clear');
};

const retake = () => {
    clearPhoto();
    if (hasCamera.value) {
        startCamera();
    } else {
        mode.value = 'idle';
    }
};

const openGallery = () => {
    // Trigger hidden file input
    document.getElementById('receipt-file-input')?.click();
};

// Watch for external clearing
watch(
    () => props.receiptPreview,
    (val) => {
        if (val === null || val === undefined) {
            capturedImage.value = null;
            capturedBlob.value = null;
            mode.value = 'idle';
        } else if (val) {
            capturedImage.value = val;
            mode.value = 'preview';
        }
    },
);
</script>

<template>
    <div class="space-y-2">
        <!-- Hidden file input -->
        <input
            id="receipt-file-input"
            type="file"
            accept="image/*"
            capture="environment"
            @change="handleFileUpload"
            class="hidden"
        />

        <!-- Error message -->
        <div
            v-if="errorMsg"
            class="flex items-start gap-2 rounded-xl border border-destructive/20 bg-destructive/10 p-2.5"
        >
            <AlertCircle class="mt-0.5 h-3.5 w-3.5 shrink-0 text-destructive" />
            <p class="text-[10px] font-medium text-destructive">
                {{ errorMsg }}
            </p>
        </div>

        <!-- IDLE STATE: Show action buttons -->
        <div v-if="mode === 'idle'" class="flex items-center gap-2">
            <button
                v-if="hasCamera"
                @click="startCamera"
                class="flex items-center gap-1.5 rounded-xl border border-border/40 bg-muted/20 px-3 py-2 text-[10px] font-bold transition-colors hover:bg-muted/40 active:scale-95"
            >
                <Camera class="h-3.5 w-3.5" /> Scan Receipt
            </button>
            <button
                @click="openGallery"
                class="flex items-center gap-1.5 rounded-xl border border-border/40 bg-muted/20 px-3 py-2 text-[10px] font-bold transition-colors hover:bg-muted/40 active:scale-95"
            >
                <Image class="h-3.5 w-3.5" /> Upload Photo
            </button>
        </div>

        <!-- CAMERA MODE: Live viewfinder -->
        <div
            v-if="mode === 'camera'"
            class="relative overflow-hidden rounded-xl bg-gray-900"
        >
            <video
                ref="videoRef"
                autoplay
                playsinline
                class="aspect-[4/3] w-full object-cover"
            ></video>

            <!-- Viewfinder frame overlay -->
            <div
                class="pointer-events-none absolute inset-4 rounded-xl border-2 border-dashed border-border/40"
            ></div>

            <!-- Scanning line animation -->
            <div
                class="pointer-events-none absolute top-0 right-0 left-0 h-0.5 bg-primary/40"
            ></div>

            <!-- Instructions -->
            <div
                class="absolute top-3 left-1/2 -translate-x-1/2 rounded-full bg-black/50 px-3 py-1 backdrop-blur-sm"
            >
                <p class="text-[9px] font-semibold text-white/80">
                    Position receipt within frame
                </p>
            </div>

            <!-- Bottom controls -->
            <div
                class="absolute right-0 bottom-0 left-0 flex items-center justify-center gap-6 bg-black/60 p-4"
            >
                <button
                    @click="
                        stopCamera();
                        mode = 'idle';
                    "
                    class="flex flex-col items-center gap-1 text-white/70 transition-colors hover:text-white"
                >
                    <X class="h-5 w-5" />
                    <span class="text-[8px] font-semibold">Cancel</span>
                </button>
                <button
                    @click="capturePhoto"
                    class="flex flex-col items-center gap-1"
                >
                    <div
                        class="flex h-14 w-14 items-center justify-center rounded-full border-4 border-white transition-transform"
                    >
                        <div
                            class="h-11 w-11 rounded-full bg-white/20 transition-colors hover:bg-white/30"
                        ></div>
                    </div>
                    <span class="text-[8px] font-semibold text-white"
                        >Capture</span
                    >
                </button>
                <button
                    @click="openGallery"
                    class="flex flex-col items-center gap-1 text-white/70 transition-colors hover:text-white"
                >
                    <Image class="h-5 w-5" />
                    <span class="text-[8px] font-semibold">Gallery</span>
                </button>
            </div>

            <!-- Hidden canvas for capturing -->
            <canvas ref="canvasRef" class="hidden"></canvas>
        </div>

        <!-- PREVIEW MODE: Show captured/uploaded photo -->
        <div
            v-if="mode === 'preview' && capturedImage"
            class="relative overflow-hidden rounded-xl border border-border/30"
        >
            <img
                :src="capturedImage"
                alt="Receipt"
                class="max-h-70 w-full bg-muted/20 object-contain"
            />

            <!-- Action overlay -->
            <div class="absolute top-2 right-2 flex gap-1">
                <button
                    @click="retake"
                    class="rounded-lg bg-black/50 p-1.5 text-white backdrop-blur-sm transition-colors hover:bg-black/70"
                    title="Retake"
                >
                    <Camera class="h-3.5 w-3.5" />
                </button>
                <button
                    @click="clearPhoto"
                    class="rounded-lg bg-black/50 p-1.5 text-white backdrop-blur-sm transition-colors hover:bg-destructive/70"
                    title="Remove"
                >
                    <Trash2 class="h-3.5 w-3.5" />
                </button>
            </div>

            <!-- Badge -->
            <div
                class="absolute bottom-2 left-2 flex items-center gap-1 rounded-full bg-black/50 px-2 py-1 backdrop-blur-sm"
            >
                <Check class="h-3 w-3 text-primary" />
                <span class="text-[9px] font-bold text-white"
                    >Receipt attached</span
                >
            </div>
        </div>
    </div>
</template>

<style scoped>
/* Override dark input styles for the video element */
video::-webkit-media-controls {
    display: none !important;
}
</style>
