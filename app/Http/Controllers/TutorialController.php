<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class TutorialController extends Controller
{
    public function switchApp(): View
    {
        $latestReleaseUrl = 'https://github.com/NPShop/NPShopSwitch/releases/latest';

        $steps = [
            'No seu PC ou celular, clique em "Baixar último release" para abrir a página oficial da versão mais recente.',
            'Baixe o arquivo do release correspondente ao app do NPShop.',
            'Se o arquivo estiver compactado (.zip/.rar), descompacte para acessar os arquivos finais.',

            'Localize o arquivo principal com extensão .nro.',

            'Escolha um dos métodos abaixo para transferir o arquivo:',

            'Método 1 (Recomendado - SD direto): Desligue o Nintendo Switch completamente e remova o cartão microSD com segurança.',
            'Conecte o microSD ao computador usando um leitor de cartão.',
            'Acesse a pasta "switch" na raiz do microSD.',
            'Copie o arquivo .nro para dentro da pasta "switch".',

            'Método 2 (FTP): Com o Switch ligado e conectado à mesma rede Wi-Fi, inicie um servidor FTP (ex: ftpd).',
            'No computador/celular, conecte via cliente FTP (ex: FileZilla).',
            'Acesse a pasta "switch" no SD e envie o arquivo .nro para lá.',

            'Método 3 (MTP): Conecte o Switch ao PC via cabo USB utilizando um homebrew com suporte MTP.',
            'Acesse o armazenamento do SD pelo computador.',
            'Copie o arquivo .nro para a pasta "switch".',

            'Método 4 (DBI): Abra o DBI no Switch e utilize o modo MTP ou "Run MTP responder".',
            'No PC, acesse o SD exposto e copie o arquivo .nro para a pasta "switch".',

            'Após copiar o arquivo, ejete/desconecte o dispositivo com segurança (se aplicável).',
            'Insira o microSD de volta no Switch (caso tenha removido) e ligue o console.',
            'Abra o Homebrew Menu e execute o app para confirmar que carregou corretamente.',
        ];

        $tips = [
            'Sempre faça backup do microSD antes de qualquer instalação ou atualização.',
            'O arquivo .nro deve ficar dentro da pasta "switch" para aparecer no Homebrew Menu.',
            'Evite renomear o arquivo .nro ou pastas principais, a menos que saiba o que está fazendo.',
            'Certifique-se de que o nome do arquivo não contém caracteres especiais incompatíveis.',
            'Se o app não aparecer, verifique se está iniciando o Homebrew Menu corretamente (Album ou override).',
            'Em caso de erro, remova o .nro recém-adicionado e teste novamente.',
            'Para atualizações, basta substituir o arquivo .nro antigo pelo novo.',
        ];

        return view('tutorials.switch-app', compact('latestReleaseUrl', 'steps', 'tips'));
    }

    public function switchGuides(): View
    {
        $guides = [
            [
                'title' => 'Onboarding e conexão de nuvem',
                'summary' => 'Primeiro acesso ao NPShop para conectar Google Drive ou OneDrive e preparar a conta para sincronização.',
                'steps' => [
                    'Acesse sua conta e abra o painel principal.',
                    'Conecte um provedor de nuvem (Google Drive ou OneDrive) com permissão OAuth.',
                    'Valide se o token foi salvo e se as pastas estão listadas no app.',
                    'Defina uma pasta principal para manter seus backups legais inseridos na plataforma.',
                ],
                'cta' => 'Abrir dashboard',
                'cta_route' => route('dashboard'),
            ],
            [
                'title' => 'Upload e organização de backups',
                'summary' => 'Fluxo para enviar backups legais inseridos pelo usuário, manter versões e localizar arquivos por TitleID.',
                'steps' => [
                    'Envie arquivos no módulo de Saves ou via integração de nuvem.',
                    'Use nomeação padrão com jogo, TitleID e data para facilitar a busca.',
                    'Acompanhe o histórico de versões e mantenha checkpoints antes de alterações.',
                    'Use os filtros para encontrar rapidamente o backup correto por jogo e console.',
                ],
                'cta' => 'Gerenciar saves',
                'cta_route' => route('save.index'),
            ],
            [
                'title' => 'Operação por dispositivos autorizados',
                'summary' => 'Registre consoles para liberar fluxos de sincronização e controles de segurança da plataforma.',
                'steps' => [
                    'Cadastre o device_id e aprove o dispositivo no painel.',
                    'Mantenha firmware e identificadores do console atualizados no sistema.',
                    'Monitore status de sincronização e execução de tarefas por job.',
                    'Revogue consoles que não estão mais em uso para reduzir risco de acesso indevido.',
                ],
                'cta' => 'Gerenciar consoles',
                'cta_route' => route('devices.index'),
            ],
            [
                'title' => 'Restauração e instalação de backups legais',
                'summary' => 'Use somente backups legais inseridos pelo usuário e associados à mídia original de sua propriedade.',
                'steps' => [
                    'Selecione no NPShop a versão compatível com firmware e região do seu ambiente.',
                    'Baixe o pacote correto e valide o conteúdo antes de aplicar.',
                    'Execute restauração de save e instalação de backups legais inseridos na plataforma pelo usuário.',
                    'Mantenha uma cópia anterior para rollback seguro caso seja necessário.',
                ],
                'cta' => 'Abrir biblioteca',
                'cta_route' => route('game.index'),
            ],
            [
                'title' => 'Compartilhamento e biblioteca comunitária',
                'summary' => 'Compartilhe links com controle e adicione conteúdo comunitário na sua biblioteca pessoal.',
                'steps' => [
                    'Abra sua biblioteca de jogos e compartilhe cada titulo direto no card.',
                    'Gere link público e acompanhe visualizações e acessos.',
                    'Importe para sua biblioteca itens da comunidade que você deseja acompanhar.',
                    'Desative ou remova links quando o compartilhamento não for mais necessário.',
                ],
                'cta' => 'Abrir biblioteca',
                'cta_route' => route('game.index'),
            ],
        ];

        $curiosities = [
            [
                'title' => 'A plataforma registra o ciclo completo do backup',
                'content' => 'Cada etapa (upload, processamento e download) pode ser rastreada para facilitar auditoria e suporte.',
            ],
            [
                'title' => 'Firmware e metadados impactam compatibilidade',
                'content' => 'Antes de restaurar, confirme versão de firmware, TitleID e origem do backup para reduzir erros de compatibilidade.',
            ],
            [
                'title' => 'Consoles autorizados elevam segurança operacional',
                'content' => 'Ao limitar a operação a dispositivos aprovados, você reduz riscos e mantém melhor controle sobre sua biblioteca.',
            ],
        ];

        $operations = [
            ['title' => 'Painel Web', 'content' => 'Gestão diária de biblioteca, filtros, jobs e contas conectadas.'],
            ['title' => 'Integração Cloud', 'content' => 'Google Drive e OneDrive para sincronização de backups legais do usuário.'],
            ['title' => 'Console autorizado', 'content' => 'Aprovação de dispositivos para operações controladas e mais seguras.'],
            ['title' => 'Biblioteca comunitária', 'content' => 'Descoberta e importação de conteúdo compartilhado com controle por usuário.'],
        ];

        $disclaimer = 'Este material é voltado para backup e restauração de dados legítimos. Quando mencionamos instalação, tratamos exclusivamente da instalação de backups legais inseridos na plataforma pelo usuário e vinculados à mídia original de sua propriedade.';

        return view('tutorials.switch', compact('guides', 'curiosities', 'operations', 'disclaimer'));
    }
}
