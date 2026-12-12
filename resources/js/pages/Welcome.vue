<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { dashboard, login } from '@/routes';

const page = usePage();
const appName = page.props.name;

// Exemplo ilustrativo de um piso: físico − comprometido = disponível.
const example = {
    physical: '1.250,00',
    committed: '380,00',
    available: '870,00',
};

const features = [
    {
        title: 'Vendas e entregas',
        text: 'Retirada imediata baixa na hora. Entrega futura reserva o piso e só baixa quando sai do depósito.',
    },
    {
        title: 'Entradas e devoluções',
        text: 'Compras de fornecedor e devoluções de cliente somam no físico, sempre com o número do documento.',
    },
    {
        title: 'Kardex',
        text: 'Cada movimentação fica registrada com usuário, data e saldo após o evento. Nada é apagado.',
    },
];
</script>

<template>
    <Head title="Controle de estoque de pisos" />

    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <header class="mx-auto flex w-full max-w-5xl items-center justify-between px-6 py-6">
            <div class="flex items-center gap-2.5">
                <AppLogoIcon class="size-7 fill-current text-foreground" />
                <span class="font-semibold tracking-tight">{{ appName }}</span>
            </div>

            <Button v-if="$page.props.auth.user" as-child>
                <Link :href="dashboard()">Abrir dashboard</Link>
            </Button>
            <Button v-else variant="outline" as-child>
                <Link :href="login()">Entrar</Link>
            </Button>
        </header>

        <main class="mx-auto w-full max-w-5xl flex-1 px-6 pt-10 pb-16 sm:pt-20">
            <h1 class="max-w-2xl text-4xl leading-tight font-semibold tracking-tight sm:text-5xl">
                Quanto piso você pode vender agora?
            </h1>
            <p class="mt-5 max-w-xl text-lg text-muted-foreground">
                Controle de estoque de pisos em m², com saldo físico, comprometido e disponível separados para cada produto.
            </p>

            <div class="mt-8">
                <Button v-if="$page.props.auth.user" size="lg" as-child>
                    <Link :href="dashboard()">Abrir dashboard</Link>
                </Button>
                <Button v-else size="lg" as-child>
                    <Link :href="login()">Entrar no sistema</Link>
                </Button>
            </div>

            <!-- Equação central do sistema -->
            <section class="mt-16 sm:mt-24" aria-labelledby="equacao">
                <h2 id="equacao" class="text-sm font-medium text-muted-foreground">Como o saldo é calculado (exemplo de um piso)</h2>

                <div class="mt-4 flex flex-col items-stretch gap-3 sm:flex-row sm:items-center">
                    <div class="flex-1 rounded-md border p-5">
                        <p class="text-sm text-muted-foreground">Físico</p>
                        <p class="mt-1 text-3xl font-semibold tabular-nums">
                            {{ example.physical }} <span class="text-base font-normal text-muted-foreground">m²</span>
                        </p>
                        <p class="mt-3 text-sm text-muted-foreground">O que está no depósito agora.</p>
                    </div>

                    <span class="self-center text-2xl text-muted-foreground" aria-label="menos">−</span>

                    <div class="flex-1 rounded-md border border-amber-500/50 bg-amber-500/10 p-5">
                        <p class="text-sm text-amber-700 dark:text-amber-300">Comprometido</p>
                        <p class="mt-1 text-3xl font-semibold tabular-nums">
                            {{ example.committed }} <span class="text-base font-normal text-muted-foreground">m²</span>
                        </p>
                        <p class="mt-3 text-sm text-muted-foreground">Já vendido, aguardando retirada ou entrega.</p>
                    </div>

                    <span class="self-center text-2xl text-muted-foreground" aria-label="igual a">=</span>

                    <div class="flex-1 rounded-md border border-emerald-500/50 bg-emerald-500/10 p-5">
                        <p class="text-sm text-emerald-700 dark:text-emerald-300">Disponível</p>
                        <p class="mt-1 text-3xl font-semibold tabular-nums">
                            {{ example.available }} <span class="text-base font-normal text-muted-foreground">m²</span>
                        </p>
                        <p class="mt-3 text-sm text-muted-foreground">Livre para novas vendas.</p>
                    </div>
                </div>
            </section>

            <section class="mt-16 sm:mt-24" aria-label="Recursos">
                <dl class="grid gap-x-10 gap-y-8 sm:grid-cols-3">
                    <div v-for="feature in features" :key="feature.title" class="border-t pt-4">
                        <dt class="font-medium">{{ feature.title }}</dt>
                        <dd class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ feature.text }}</dd>
                    </div>
                </dl>
            </section>
        </main>

        <footer class="mx-auto w-full max-w-5xl px-6 pb-8 text-sm text-muted-foreground">
            Sistema de uso interno, acessível apenas na rede da empresa.
        </footer>
    </div>
</template>