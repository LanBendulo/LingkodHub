import { Link } from 'react-router-dom';
import { RESIDENT_TODO, formatBookingDate, formatBookingTime } from '../../utils/bookings';
import '../../pages/resident/ResidentAccount.css';

/** Bookings waiting on the resident (`needsAction` from GET /resident/overview). Renders nothing when there are none. */
const ResidentTodoList = ({ items }) => {
  if (!items?.length) return null;

  return (
    <section className="ra-todo" aria-labelledby="ra-todo-title">
      <h2 id="ra-todo-title">
        <i className="bi bi-exclamation-circle"></i>
        {items.length === 1 ? '1 booking needs your action' : `${items.length} bookings need your action`}
      </h2>
      <ul>
        {items.map((item) => {
          const todo = RESIDENT_TODO[item.action];
          return (
            <li key={item.id}>
              <Link to={`/resident/bookings/${item.id}`}>
                <span className="ra-todo-action"><i className={`bi ${todo.icon}`}></i>{todo.label}</span>
                <span className="ra-todo-what">
                  {item.service} with {item.provider} · {formatBookingDate(item.date)}, {formatBookingTime(item.time)}
                </span>
                <span className="ra-todo-ref">{item.reference}</span>
                <i className="bi bi-chevron-right" aria-hidden="true"></i>
              </Link>
            </li>
          );
        })}
      </ul>
    </section>
  );
};

export default ResidentTodoList;
