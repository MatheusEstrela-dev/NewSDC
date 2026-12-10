// Registry central de icones de identidade visual por modulo (SVG otimizado).
// Importa como URL (?url) para funcionar com ou sem vite-svg-loader.
import apartment from '../../images/modulos/apartment.svg?url';
import box from '../../images/modulos/box.svg?url';
import chart from '../../images/modulos/chart.svg?url';
import cistern from '../../images/modulos/cistern.svg?url';
import drop from '../../images/modulos/drop.svg?url';
import file from '../../images/modulos/file.svg?url';
import house from '../../images/modulos/house.svg?url';
import hydrant from '../../images/modulos/hydrant.svg?url';
import officeBuilding from '../../images/modulos/office-building.svg?url';
import shield from '../../images/modulos/shield.svg?url';
import warning from '../../images/modulos/warning.svg?url';
import tankTruck from '../../images/modulos/tank-truck.svg?url';
import heartAttack from '../../images/modulos/heart-attack.svg?url';
import helpDesk from '../../images/modulos/help-desk.svg?url';
import bookshelf from '../../images/modulos/bookshelf.svg?url';
import certificate from '../../images/modulos/certificate.svg?url';
import clock from '../../images/modulos/clock.svg?url';
import mountains from '../../images/modulos/mountains.svg?url';
// Arte raster (PNG); as demais sao SVG, mas o PageHeader aceita os dois.
import notification from '../../images/modulos/notification.png?url';
import user from '../../images/modulos/user.png?url';
import trofeu from '../../images/modulos/trofeu.png?url';
import inventario from '../../images/modulos/inventario.png?url';
import montanha from '../../images/modulos/montanha.png?url';

// Catalogo bruto (todas as artes disponiveis).
export const ICONS = {
  apartment, box, chart, cistern, drop, file, house, hydrant,
  'office-building': officeBuilding, shield, 'tank-truck': tankTruck,
  'heart-attack': heartAttack, 'help-desk': helpDesk, bookshelf, certificate, clock, mountains,
  notification, trofeu, inventario, montanha,
};

// Mapa modulo -> icone (confirmado pelo usuario).
export const MODULE_ICONS = {
  orgaos: officeBuilding,
  prefeituras: apartment,
  estoque: box,
  decretacoes: chart,
  cisternas: cistern,
  pmda: drop,
  rat: file,
  inicio: house,
  dashboard: house,
  ranking: trofeu,
  tdap: tankTruck,
  'plano-contingencia': shield,
  // Placas de advertencia: o sino ja e das Notificacoes internas.
  alertas: warning,
  'ajuda-humanitaria': heartAttack,
  demandas: helpDesk,
  treinamento: certificate,
  plantao: clock,
  pae: montanha,
  notificacoes: notification,
  permissionamento: user,
  inventario,
  acessos: inventario,
  'notas-tecnicas': bookshelf,
};

/** Retorna a URL do icone do modulo (ou null se nao mapeado). */
export function moduleIcon(modulo) {
  return MODULE_ICONS[modulo] ?? null;
}
